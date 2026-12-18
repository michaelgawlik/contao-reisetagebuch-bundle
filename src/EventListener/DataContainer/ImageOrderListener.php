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
use MichaelGawlik\ReisetagebuchBundle\Media\ImageOrder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Sortiert die Bilder eines Reisepunkts beim Speichern nach Aufnahmezeit –
 * außer die Reisende hat „Manuell“ gewählt, dann bleibt ihre Reihenfolge.
 */
class ImageOrderListener
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ContaoFramework $framework,
        private readonly CaptureTimeReader $captureTimeReader,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    #[AsCallback(table: 'tl_trip_point', target: 'config.onsubmit')]
    public function onSubmit(DataContainer $dc): void
    {
        $row = $this->connection->fetchAssociative('SELECT images, imagesSortBy FROM tl_trip_point WHERE id = ?', [(int) $dc->id]);

        if (false === $row || 'custom' === $row['imagesSortBy']) {
            return;
        }

        $uuids = StringUtil::deserialize($row['images'], true);

        if (\count($uuids) < 2) {
            return;
        }

        $sorted = $this->sortByCaptureTime($uuids);

        if ($sorted !== array_values($uuids)) {
            $this->connection->update('tl_trip_point', ['images' => serialize($sorted)], ['id' => (int) $dc->id]);
        }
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

        return ImageOrder::byCaptureTime($images);
    }
}
