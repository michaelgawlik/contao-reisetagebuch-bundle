<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\DataContainer;
use Contao\FilesModel;
use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use MichaelGawlik\ReisetagebuchBundle\Media\CaptureTimeReader;
use MichaelGawlik\ReisetagebuchBundle\Media\MediaOrder;
use MichaelGawlik\ReisetagebuchBundle\Media\MediaUploadStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reihenfolge der Bilder: Manuell geht immer, sonst nach Aufnahmezeit.
 *
 * - Zieht die Reisende Bilder in eine andere Reihenfolge, stellt sich „Reihenfolge der Bilder“
 *   beim Speichern von selbst auf „Manuell“ und die Reihenfolge bleibt.
 * - Neu hinzugefügte Bilder ändern nichts daran (Contao hängt sie hinten an).
 * - Steht das Feld auf „Nach Aufnahmezeit“, wird beim Speichern danach sortiert.
 */
class MediaOrderListener
{
    /** @var array<int, bool> Reisepunkt-ID → wurde in dieser Anfrage von Hand umsortiert */
    private array $reordered = [];

    /** @var array<int, string> Reisepunkt-ID → in dieser Anfrage ausdrücklich gewählte Sortierung */
    private array $chosen = [];

    /** @var array<int, list<string>> Reisepunkt-ID → in dieser Anfrage hochgeladene Dateien (projektrelativ) */
    private array $uploaded = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly ContaoFramework $framework,
        private readonly CaptureTimeReader $captureTimeReader,
        private readonly MediaUploadStore $uploadStore,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * Contaos Upload-Feld liefert die hochgeladenen Dateien (temporär). Sie werden erst nach dem
     * Speichern einsortiert, wenn Datum und Reise feststehen. Das Feld selbst speichert nichts.
     */
    #[AsCallback(table: 'tl_trip_point', target: 'fields.mediaUpload.save')]
    public function onSaveUpload(mixed $value, DataContainer $dc): mixed
    {
        // Contao reicht Mehrfachwerte serialisiert an die save_callbacks weiter
        $paths = array_values(array_filter(StringUtil::deserialize($value, true), 'is_string'));

        if ($paths) {
            $this->uploaded[(int) $dc->id] = $paths;
        }

        return null;
    }

    /**
     * Vor dem Speichern: Hat sich die Reihenfolge der schon vorhandenen Bilder geändert?
     */
    #[AsCallback(table: 'tl_trip_point', target: 'fields.media.save')]
    public function onSaveImages(mixed $value, DataContainer $dc): mixed
    {
        $before = StringUtil::deserialize($this->connection->fetchOne('SELECT media FROM tl_trip_point WHERE id = ?', [(int) $dc->id]), true);
        $after = StringUtil::deserialize($value, true);

        $this->reordered[(int) $dc->id] = self::isReordered(array_values($before), array_values($after));

        return $value;
    }

    /**
     * Vor dem Speichern: Hat die Reisende die Sortierung ausdrücklich umgestellt?
     */
    #[AsCallback(table: 'tl_trip_point', target: 'fields.mediaSortBy.save')]
    public function onSaveSortBy(mixed $value, DataContainer $dc): mixed
    {
        $before = (string) $this->connection->fetchOne('SELECT mediaSortBy FROM tl_trip_point WHERE id = ?', [(int) $dc->id]);

        if ($before !== (string) $value) {
            $this->chosen[(int) $dc->id] = (string) $value;
        }

        return $value;
    }

    #[AsCallback(table: 'tl_trip_point', target: 'config.onsubmit')]
    public function onSubmit(DataContainer $dc): void
    {
        $id = (int) $dc->id;
        $row = $this->connection->fetchAssociative('SELECT p.media, p.mediaSortBy, p.date, t.alias AS tripAlias FROM tl_trip_point p LEFT JOIN tl_trip t ON t.id = p.pid WHERE p.id = ?', [$id]);

        if (false === $row) {
            return;
        }

        // Neu hochgeladene Dateien in den Ordner der Reise legen und an die Galerie anhängen
        if ($paths = $this->uploaded[$id] ?? []) {
            unset($this->uploaded[$id]);
            $folder = $this->uploadStore->targetFolder((string) $row['tripAlias'], (int) $row['date']);
            $new = $this->uploadStore->store($paths, $folder);

            if ($new) {
                $row['media'] = serialize([...StringUtil::deserialize($row['media'], true), ...$new]);
                $this->connection->update('tl_trip_point', ['media' => $row['media']], ['id' => $id]);
            }
        }

        // Ausdrückliche Wahl gewinnt; sonst macht Umsortieren per Ziehen daraus „Manuell“
        $mode = $this->chosen[$id] ?? (($this->reordered[$id] ?? false) ? 'custom' : $row['mediaSortBy']);
        unset($this->chosen[$id], $this->reordered[$id]);

        if ($mode !== $row['mediaSortBy']) {
            $this->connection->update('tl_trip_point', ['mediaSortBy' => $mode], ['id' => $id]);
        }

        if ('custom' === $mode) {
            return;
        }

        $uuids = StringUtil::deserialize($row['media'], true);

        if (\count($uuids) < 2) {
            return;
        }

        $sorted = $this->sortByCaptureTime($uuids);

        if ($sorted !== array_values($uuids)) {
            $this->connection->update('tl_trip_point', ['media' => serialize($sorted)], ['id' => $id]);
        }
    }

    /**
     * Wurden Bilder, die vorher schon da waren, untereinander anders angeordnet?
     * Hinzufügen und Entfernen allein zählt nicht als Umsortieren.
     *
     * @param list<string> $before
     * @param list<string> $after
     */
    public static function isReordered(array $before, array $after): bool
    {
        $keptBefore = array_values(array_filter($before, static fn (string $uuid): bool => \in_array($uuid, $after, true)));
        $keptAfter = array_values(array_filter($after, static fn (string $uuid): bool => \in_array($uuid, $before, true)));

        return $keptBefore !== $keptAfter;
    }

    /**
     * @param list<string> $uuids binäre UUIDs aus tl_files
     *
     * @return list<string>
     */
    public function sortByCaptureTime(array $uuids): array
    {
        $files = $this->framework->getAdapter(FilesModel::class);
        $images = [];

        foreach ($uuids as $uuid) {
            $file = $files->findByUuid($uuid);
            $path = $file ? $this->projectDir.'/'.$file->path : '';

            $images[] = [
                'key' => $uuid,
                'name' => $file ? basename($file->path) : '',
                'captured' => $path ? $this->captureTimeReader->read($path) : null,
            ];
        }

        return MediaOrder::byCaptureTime($images);
    }
}
