<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Frontend;

use Contao\ContentModel;
use Contao\Controller;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Image\Studio\Studio;
use Contao\CoreBundle\Intl\Countries;
use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use MichaelGawlik\ReisetagebuchBundle\Media\CaptureTimeReader;
use MichaelGawlik\ReisetagebuchBundle\Media\GpxTrack;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Path;

/**
 * Bereitet Reisen und Reisepunkte für die Frontend-Templates auf (nur Arrays, keine Ausgabe).
 * Die Templates entscheiden über das Markup und sind im Template Studio überschreibbar.
 */
class TripPresenter
{
    public const VIDEO_EXTENSIONS = ['mp4', 'm4v', 'mov', 'webm'];

    /** @var array<int, array<string, mixed>> */
    private array $companions = [];

    /** @var array<int, array<string, mixed>> */
    private array $types = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly ContaoFramework $framework,
        private readonly Studio $studio,
        private readonly Countries $countries,
        private readonly CaptureTimeReader $captureTimeReader,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * Alle veröffentlichten Reisen, neueste zuerst, optional gefiltert.
     *
     * Innerhalb eines Filters gilt „oder“, zwischen den Filtern „und“.
     *
     * @param array{land?: list<string>, art?: list<string>, mit?: list<string>} $filter
     *
     * @return list<array<string, mixed>>
     */
    public function trips(array $filter, mixed $imageSize, string $locale): array
    {
        $rows = $this->connection->fetchAllAssociative("SELECT * FROM tl_trip WHERE published = 1 ORDER BY startDate = 0 DESC, startDate DESC, id DESC");
        $land = array_map('strtoupper', $filter['land'] ?? []);
        $typeIds = array_map(fn ($a) => (int) ($this->typeByAlias($a)['id'] ?? 0), $filter['art'] ?? []);
        $companionIds = array_map(fn ($a) => (int) ($this->companionByAlias($a)['id'] ?? 0), $filter['mit'] ?? []);
        $trips = [];

        foreach ($rows as $row) {
            $countries = StringUtil::deserialize($row['countries'], true);
            $types = array_map('intval', StringUtil::deserialize($row['filterTypes'], true));
            $people = array_map('intval', StringUtil::deserialize($row['filterCompanions'], true));

            if ($land && !array_intersect($land, $countries)) {
                continue;
            }

            if ($typeIds && !array_intersect($typeIds, $types)) {
                continue;
            }

            if ($companionIds && !array_intersect($companionIds, $people)) {
                continue;
            }

            $trips[] = $this->tripSummary($row, $imageSize, $locale);
        }

        return $trips;
    }

    /**
     * Filterwerte, die in den Reisen vorkommen (für die Filterleiste).
     *
     * @return array{land: array<string, string>, art: array<string, string>, mit: array<string, string>}
     */
    /**
     * Reise für den Kopf der Startseite: die Reise, auf der gerade jemand unterwegs ist
     * (Status „travelling“, mit dem zuletzt erfassten Punkt), sonst die zuletzt begonnene Reise.
     *
     * @return array<string, mixed>|null
     */
    public function heroTrip(mixed $imageSize, string $locale): array|null
    {
        $row = $this->connection->fetchAssociative("SELECT * FROM tl_trip WHERE published = 1 AND status = 'travelling' ORDER BY startDate DESC, id DESC LIMIT 1")
            ?: $this->connection->fetchAssociative("SELECT * FROM tl_trip WHERE published = 1 AND status <> 'planned' AND startDate > 0 ORDER BY startDate DESC, id DESC LIMIT 1");

        if (false === $row) {
            return null;
        }

        $trip = $this->trip($row, $imageSize, $locale);
        $trip['travelling'] = 'travelling' === $row['status'];
        $trip['lastPoint'] = $trip['points'] ? end($trip['points']) : null;

        if ($trip['lastPoint']) {
            $trip['lastPoint']['dateLabel'] = $this->format($trip['lastPoint']['date'], 'EEEE, d. MMMM y', $locale);
        }

        // Unterwegs: Bild des letzten Punkts (Foto oder Videostandbild), sonst Titelbild der Reise
        if ($trip['travelling'] && ($trip['lastPoint']['lead']['picture'] ?? null)) {
            $trip['hero'] = $trip['lastPoint']['lead']['picture'];
        }

        $trip['routeSvg'] = $this->routeSvg($trip['points']);

        return $trip;
    }

    /**
     * Route als SVG-Pfad (gleiche Projektion und Bögen wie im Kopf der Reiseseite), ohne Kartendienst.
     *
     * @return array{d: string, dots: list<array{x: float, y: float, title: string}>}|null
     */
    private function routeSvg(array $points): array|null
    {
        if (\count($points) < 1) {
            return null;
        }

        $pad = 30;
        $size = 400;
        $lngs = array_column($points, 'lng');
        $lats = array_column($points, 'lat');
        [$minX, $maxX, $minY, $maxY] = [min($lngs), max($lngs), min($lats), max($lats)];
        $sc = ($size - 2 * $pad) / max($maxX - $minX, $maxY - $minY, 1e-6);
        $ox = ($size - ($maxX - $minX) * $sc) / 2;
        $oy = ($size - ($maxY - $minY) * $sc) / 2;
        $xy = static fn (array $p): array => [round($ox + ($p['lng'] - $minX) * $sc, 1), round($size - ($oy + ($p['lat'] - $minY) * $sc), 1)];

        $d = '';
        $dots = [];

        foreach ($points as $i => $p) {
            [$x, $y] = $xy($p);
            $dots[] = ['x' => $x, 'y' => $y, 'title' => $p['place'] ?: $p['title']];

            if (0 === $i) {
                $d .= "M$x,$y";
                continue;
            }

            // Quadratischer Bogen wie arc(a, b, …, -0.18) im Skript
            [$ax, $ay] = $xy($points[$i - 1]);
            $cx = round(($ax + $x) / 2 + ($y - $ay) * 0.18, 1);
            $cy = round(($ay + $y) / 2 - ($x - $ax) * 0.18, 1);
            $d .= " Q$cx,$cy $x,$y";
        }

        return ['d' => $d, 'dots' => $dots];
    }

    public function filterOptions(string $locale): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT countries, filterTypes, filterCompanions FROM tl_trip WHERE published = 1');
        $names = $this->countries->getCountries($locale);
        $land = $art = $mit = [];

        foreach ($rows as $row) {
            foreach (StringUtil::deserialize($row['countries'], true) as $cc) {
                $land[strtolower((string) $cc)] = $names[$cc] ?? $cc;
            }

            foreach (StringUtil::deserialize($row['filterTypes'], true) as $id) {
                if ($t = $this->type((int) $id)) {
                    $art[$t['alias']] = self::text($t['title']);
                }
            }

            foreach (StringUtil::deserialize($row['filterCompanions'], true) as $id) {
                if ($c = $this->companion((int) $id)) {
                    $mit[$c['alias']] = self::text($c['name']);
                }
            }
        }

        asort($land, SORT_LOCALE_STRING);
        asort($art, SORT_LOCALE_STRING);
        asort($mit, SORT_LOCALE_STRING);

        return ['land' => $land, 'art' => $art, 'mit' => $mit];
    }

    public function findTrip(string $aliasOrId): array|null
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM tl_trip WHERE published = 1 AND (alias = ? OR id = ?)',
            [$aliasOrId, ctype_digit($aliasOrId) ? (int) $aliasOrId : 0],
        );

        return false === $row ? null : $row;
    }

    /**
     * Vollständige Reise mit Punkten, Tagen, Fakten und Kartendaten.
     *
     * @return array<string, mixed>
     */
    public function trip(array $row, mixed $imageSize, string $locale, string $companionFilter = ''): array
    {
        $names = $this->countries->getCountries($locale);
        $tripTypes = $this->typeList(StringUtil::deserialize($row['types'], true));
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM tl_trip_point WHERE pid = ? AND published = 1 ORDER BY date, id', [$row['id']]);

        $start = $rows ? $this->dayStart((int) $rows[0]['date']) : 0;
        $points = [];
        $km = 0.0;
        $prev = null;
        $media = [];

        foreach ($rows as $i => $p) {
            $pos = [(float) $p['lng'], (float) $p['lat']];

            if (null !== $prev) {
                $km += GpxTrack::haversine($prev, $pos);
            }

            $prev = $pos;
            $types = $this->typeList(StringUtil::deserialize($p['types'], true));
            $companions = $this->companionList(StringUtil::deserialize($p['companions'], true));
            $gpx = $p['gpx'] ? $this->gpx($p['gpx']) : null;
            $gallery = $this->gallery(StringUtil::deserialize($p['media'], true), $imageSize);
            $media = [...$media, ...array_map(static fn ($m) => $m + ['point' => $i], $gallery)];

            $points[] = [
                'index' => $i,
                'num' => $i + 1,
                'id' => (int) $p['id'],
                'alias' => $p['alias'] ?: 'punkt-'.$p['id'],
                'title' => self::text($p['title']),
                'date' => (int) $p['date'],
                'iso' => date('c', (int) $p['date']),
                'day' => (int) round(($this->dayStart((int) $p['date']) - $start) / 86400) + 1,
                'dayKey' => date('Y-m-d', (int) $p['date']),
                'time' => date('H:i', (int) $p['date']),
                'place' => self::text($p['place']),
                'lat' => (float) $p['lat'],
                'lng' => (float) $p['lng'],
                'country' => $p['country'],
                'countryName' => $p['country'] ? ($names[$p['country']] ?? $p['country']) : '',
                'flag' => self::flag((string) $p['country']),
                'types' => $types ?: $tripTypes,
                'typesDiffer' => [] !== $types,
                'companions' => $companions,
                'author' => $p['author'] ? (string) $this->connection->fetchOne('SELECT name FROM tl_user WHERE id = ?', [$p['author']]) : '',
                'content' => $this->content((int) $p['id']),
                'lead' => $gallery[0] ?? null,
                'gallery' => \array_slice($gallery, 1),
                'videoLinks' => array_values(array_filter(StringUtil::deserialize($p['videoLinks'], true), static fn ($l) => !empty($l['url']))),
                'markers' => array_values(array_filter(StringUtil::deserialize($p['markers'], true), static fn ($m) => is_numeric($m['lat'] ?? null) && is_numeric($m['lng'] ?? null))),
                'gpx' => $gpx,
            ];
        }

        // Filter „An welchen Punkten war X dabei?“
        $companion = $this->companionByAlias($companionFilter);
        $visible = $companion
            ? array_values(array_filter($points, static fn ($p) => \in_array($companion['alias'], array_column($p['companions'], 'alias'), true)))
            : $points;

        $days = [];

        foreach ($visible as $p) {
            $days[$p['dayKey']] ??= ['day' => $p['day'], 'date' => $p['date'], 'label' => $this->format($p['date'], 'EEEE, d. MMMM y', $locale), 'points' => []];
            $days[$p['dayKey']]['points'][] = $p;
        }

        $end = $rows ? $this->dayStart((int) end($rows)['date']) : 0;
        $tripCompanions = $this->companionList(StringUtil::deserialize($row['filterCompanions'], true));
        $countryCodes = StringUtil::deserialize($row['countries'], true);

        return $this->tripSummary($row, $imageSize, $locale) + [
            'points' => $points,
            'visiblePoints' => $visible,
            'days' => array_values($days),
            'companionFilter' => $companion,
            'totalDays' => $rows ? (int) round(($end - $start) / 86400) + 1 : 0,
            'km' => $km,
            'companionsAll' => $tripCompanions,
            'countryList' => array_map(static fn ($cc) => ['code' => strtolower((string) $cc), 'name' => $names[$cc] ?? $cc, 'flag' => self::flag((string) $cc)], $countryCodes),
            'media' => $media,
            'neighbours' => $this->neighbours($row, $imageSize, $locale),
            'mapData' => array_map(static fn ($p) => [
                'id' => $p['alias'],
                'num' => $p['num'],
                'title' => $p['title'],
                'place' => $p['place'],
                'flag' => $p['flag'],
                'day' => $p['day'],
                'iso' => $p['iso'],
                'lat' => $p['lat'],
                'lng' => $p['lng'],
                'track' => $p['gpx']['line'] ?? null,
                'markers' => $p['markers'],
            ], $points),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tripSummary(array $row, mixed $imageSize, string $locale): array
    {
        $names = $this->countries->getCountries($locale);
        $hero = $row['heroImage'] ?: $this->firstImageOfTrip((int) $row['id']);
        $span = $this->connection->fetchAssociative('SELECT COUNT(*) n, MIN(date) a, MAX(date) b FROM tl_trip_point WHERE pid = ? AND published = 1', [$row['id']]);

        return [
            'id' => (int) $row['id'],
            'alias' => $row['alias'] ?: (string) $row['id'],
            'title' => self::text($row['title']),
            'teaser' => self::text($row['teaser']),
            'status' => $row['status'],
            'startDate' => (int) $row['startDate'],
            'monthYear' => $row['startDate'] ? $this->format((int) $row['startDate'], 'MMMM y', $locale) : '',
            'year' => $row['startDate'] ? date('Y', (int) $row['startDate']) : '',
            'pointCount' => (int) $span['n'],
            'dayCount' => $span['n'] ? (int) round(($this->dayStart((int) $span['b']) - $this->dayStart((int) $span['a'])) / 86400) + 1 : 0,
            'hero' => $hero ? $this->image($hero, $imageSize) : null,
            'countries' => array_map(static fn ($cc) => ['code' => strtolower((string) $cc), 'name' => $names[$cc] ?? $cc, 'flag' => self::flag((string) $cc)], StringUtil::deserialize($row['countries'], true)),
            'types' => $this->typeList(StringUtil::deserialize($row['filterTypes'], true)),
        ];
    }

    /**
     * @return array{prev: array|null, next: array|null}
     */
    private function neighbours(array $row, mixed $imageSize, string $locale): array
    {
        $prev = $this->connection->fetchAssociative('SELECT * FROM tl_trip WHERE published = 1 AND startDate > 0 AND startDate < ? ORDER BY startDate DESC LIMIT 1', [(int) $row['startDate']]);
        $next = $this->connection->fetchAssociative('SELECT * FROM tl_trip WHERE published = 1 AND startDate > ? ORDER BY startDate LIMIT 1', [(int) $row['startDate']]);

        return [
            'prev' => $prev ? $this->tripSummary($prev, $imageSize, $locale) : null,
            'next' => $next ? $this->tripSummary($next, $imageSize, $locale) : null,
        ];
    }

    private function firstImageOfTrip(int $tripId): string|null
    {
        $media = $this->connection->fetchFirstColumn('SELECT media FROM tl_trip_point WHERE pid = ? AND published = 1 ORDER BY date', [$tripId]);

        foreach ($media as $m) {
            foreach (StringUtil::deserialize($m, true) as $uuid) {
                $ext = (string) $this->connection->fetchOne('SELECT extension FROM tl_files WHERE uuid = ?', [$uuid]);

                if (!\in_array(strtolower($ext), self::VIDEO_EXTENSIONS, true)) {
                    return $uuid;
                }
            }
        }

        return null;
    }

    /**
     * Fotos und Videos in Reihenfolge; Videos mit Vorschaubild.
     *
     * @return list<array<string, mixed>>
     */
    private function gallery(array $uuids, mixed $imageSize): array
    {
        $items = [];

        foreach ($uuids as $uuid) {
            $file = $this->connection->fetchAssociative('SELECT path, extension, tripPoster FROM tl_files WHERE uuid = ?', [$uuid]);

            if (false === $file || !is_file(Path::join($this->projectDir, $file['path']))) {
                continue;
            }

            $isVideo = \in_array(strtolower((string) $file['extension']), self::VIDEO_EXTENSIONS, true);
            $picture = $isVideo ? ($file['tripPoster'] ? $this->image($file['tripPoster'], $imageSize) : null) : $this->image($uuid, $imageSize);

            $items[] = [
                'type' => $isVideo ? 'video' : 'image',
                'src' => '/'.implode('/', array_map('rawurlencode', explode('/', (string) $file['path']))),
                'mime' => $isVideo ? ('mov' === strtolower((string) $file['extension']) ? 'video/mp4' : 'video/'.strtolower((string) $file['extension'])) : null,
                'picture' => $picture,
                'ratio' => $picture ? $picture['ratio'] : 16 / 9,
                // Aufnahmeort (EXIF-GPS) – verbindet Foto und Karte
                'gps' => $isVideo ? null : $this->captureTimeReader->readGps(Path::join($this->projectDir, $file['path'])),
            ];
        }

        return $items;
    }

    /**
     * @return array{src: string, srcset: string, width: int, height: int, ratio: float, full: string}|null
     */
    private function image(string $uuid, mixed $imageSize): array|null
    {
        try {
            $img = $this->studio->createFigureBuilder()->fromUuid($uuid)->setSize($imageSize ?: [1200, 1200, 'proportional'])->build()->getImage()->getImg();
            $full = $this->studio->createFigureBuilder()->fromUuid($uuid)->setSize([2000, 2000, 'proportional'])->build()->getImage()->getImageSrc();
        } catch (\Throwable) {
            return null;
        }

        $w = (int) ($img['width'] ?? 0);
        $h = (int) ($img['height'] ?? 0);

        return [
            'src' => $img['src'],
            'srcset' => $img['srcset'] ?? $img['src'],
            'width' => $w,
            'height' => $h,
            'ratio' => $h > 0 ? round($w / $h, 3) : 1.5,
            'full' => $full,
        ];
    }

    private function content(int $pointId): string
    {
        $controller = $this->framework->getAdapter(Controller::class);
        $elements = $this->framework->getAdapter(ContentModel::class)->findPublishedByPidAndTable($pointId, 'tl_trip_point');
        $html = '';

        foreach ($elements ?? [] as $element) {
            $html .= $controller->getContentElement($element);
        }

        return $html;
    }

    private function gpx(string $uuid): array|null
    {
        $path = $this->connection->fetchOne('SELECT path FROM tl_files WHERE uuid = ?', [$uuid]);

        $track = $path ? GpxTrack::read(Path::join($this->projectDir, $path)) : null;

        return $track ? $track + ['kmLabel' => number_format($track['km'], 1, ',', '.')] : null;
    }

    private function format(int $time, string $pattern, string $locale): string
    {
        return (string) (new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, date_default_timezone_get(), null, $pattern))->format($time);
    }

    private function dayStart(int $time): int
    {
        return (int) strtotime(date('Y-m-d 00:00:00', $time));
    }

    /** @return list<array{alias: string, title: string}> */
    private function typeList(array $ids): array
    {
        return array_values(array_filter(array_map(fn ($id) => $this->type((int) $id), $ids)));
    }

    /** @return list<array{alias: string, name: string}> */
    private function companionList(array $ids): array
    {
        $list = array_values(array_filter(array_map(fn ($id) => $this->companion((int) $id), $ids)));
        usort($list, static fn ($a, $b) => strcoll($a['name'], $b['name']));

        return $list;
    }

    private function type(int $id): array|null
    {
        if (!isset($this->types[$id])) {
            $row = $this->connection->fetchAssociative('SELECT id, title, alias FROM tl_trip_type WHERE id = ?', [$id]) ?: [];
            $this->types[$id] = $row ? ['title' => self::text($row['title'])] + $row : [];
        }

        return $this->types[$id];
    }

    private function companion(int $id): array|null
    {
        if (!isset($this->companions[$id])) {
            $row = $this->connection->fetchAssociative('SELECT id, name, alias, profileUrl FROM tl_trip_companion WHERE id = ?', [$id]) ?: [];
            $this->companions[$id] = $row ? ['name' => self::text($row['name'])] + $row : [];
        }

        return $this->companions[$id];
    }

    private function typeByAlias(string $alias): array|null
    {
        return '' === $alias ? null : ($this->connection->fetchAssociative('SELECT id, title, alias FROM tl_trip_type WHERE alias = ?', [$alias]) ?: null);
    }

    private function companionByAlias(string $alias): array|null
    {
        return '' === $alias ? null : ($this->connection->fetchAssociative('SELECT id, name, alias FROM tl_trip_companion WHERE alias = ?', [$alias]) ?: null);
    }

    /** Contao speichert Eingaben mit HTML-Entities; Twig maskiert selbst. */
    /**
     * Klartext wie eingegeben – nichts wird interpretiert (auch „&nbsp;“ bleibt diese Zeichenfolge).
     * Maskiert wird erst bei der Ausgabe (Twig).
     */
    public static function text(mixed $value): string
    {
        return (string) $value;
    }

    public static function flag(string $cc): string
    {
        if (2 !== \strlen($cc)) {
            return '';
        }

        return implode('', array_map(static fn ($c) => mb_chr(127397 + \ord($c)), str_split(strtoupper($cc))));
    }
}
