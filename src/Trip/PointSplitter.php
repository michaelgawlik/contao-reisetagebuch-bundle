<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Trip;

use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use MichaelGawlik\ReisetagebuchBundle\Media\CaptureTimeReader;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Path;

/**
 * „Punkt aufteilen“: trennt ausgewählte Fotos/Videos als neuen Reisepunkt ab.
 *
 * - Datum: früheste Aufnahmezeit der Auswahl (sonst das des alten Punkts)
 * - Ort: GPS des ersten Fotos mit GPS (sonst der Ort des alten Punkts)
 * - Titel, Mitreisende, Reisearten werden übernommen; Text nicht
 * - Der neue Punkt ist zunächst unveröffentlicht.
 *
 * Wird auch vom Import genutzt.
 */
class PointSplitter
{
    public function __construct(
        private readonly Connection $connection,
        private readonly CaptureTimeReader $captureTimeReader,
        private readonly TripUpdater $tripUpdater,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * @param list<string> $selected binäre UUIDs aus der Galerie des Punkts
     *
     * @return int ID des neuen Punkts
     */
    public function split(int $pointId, array $selected, int $authorId = 0): int
    {
        $point = $this->connection->fetchAssociative('SELECT * FROM tl_trip_point WHERE id = ?', [$pointId]);

        if (false === $point) {
            throw new \InvalidArgumentException('Reisepunkt nicht gefunden');
        }

        $media = StringUtil::deserialize($point['media'], true);
        $selected = array_values(array_filter($media, static fn ($uuid) => \in_array($uuid, $selected, true)));

        if ([] === $selected) {
            throw new \InvalidArgumentException('Keine Medien ausgewählt');
        }

        $date = null;
        $gps = null;

        foreach ($selected as $uuid) {
            $path = $this->connection->fetchOne('SELECT path FROM tl_files WHERE uuid = ?', [$uuid]);

            if (!$path) {
                continue;
            }

            $abs = Path::join($this->projectDir, $path);
            $time = $this->captureTimeReader->read($abs);

            if (null !== $time && (null === $date || $time < $date)) {
                $date = $time;
            }

            $gps ??= $this->captureTimeReader->readGps($abs);
        }

        $new = $point;
        unset($new['id']);
        $new['tstamp'] = time();
        $new['date'] = $date ?? $point['date'];
        $new['alias'] = $this->uniqueAlias((string) $point['alias']);
        $new['media'] = serialize($selected);
        $new['published'] = 0;
        $new['author'] = $authorId ?: $point['author'];
        $new['gpx'] = null;
        $new['markers'] = null;
        $new['videoLinks'] = null;

        if (null !== $gps) {
            [$new['lat'], $new['lng']] = $gps;
            $new['place'] = '';
            $new['address'] = '';
        }

        $this->connection->insert('tl_trip_point', $new);
        $newId = (int) $this->connection->lastInsertId();

        $rest = array_values(array_filter($media, static fn ($uuid) => !\in_array($uuid, $selected, true)));
        $this->connection->update('tl_trip_point', ['media' => serialize($rest), 'tstamp' => time()], ['id' => $pointId]);

        $this->tripUpdater->markDirty((int) $point['pid']);

        return $newId;
    }

    private function uniqueAlias(string $alias): string
    {
        $base = '' !== $alias ? preg_replace('/-\d+$/', '', $alias) : 'punkt';

        for ($i = 2; ; ++$i) {
            $candidate = $base.'-'.$i;

            if (!$this->connection->fetchOne('SELECT 1 FROM tl_trip_point WHERE alias = ?', [$candidate])) {
                return $candidate;
            }
        }
    }
}
