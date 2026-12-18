<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use Symfony\Component\Asset\Packages;

/**
 * Bedienung des Reisepunkt-Formulars: Orts-Widget und Start mit einem Text-Element.
 */
class TripPointFormListener
{
    public function __construct(
        private readonly Connection $connection,
        private readonly Packages $packages,
    ) {
    }

    /**
     * Rendert <trip-location-picker>. Das Widget schreibt in die normalen Felder lat, lng,
     * place, address und country – Contao speichert sie wie gewohnt.
     */
    #[AsCallback(table: 'tl_trip_point', target: 'fields.locationPicker.input_field')]
    public function renderLocationPicker(DataContainer $dc): string
    {
        $record = $dc->getCurrentRecord() ?? [];

        // Bisherige Punkte der Reise (vor diesem) als Kontext auf der Karte und für die Suche
        $points = $this->connection->fetchAllAssociative(
            'SELECT title, lat, lng FROM tl_trip_point WHERE pid = ? AND id != ? AND lat IS NOT NULL AND lng IS NOT NULL AND date <= ? ORDER BY date',
            [(int) ($record['pid'] ?? 0), (int) $dc->id, (int) ($record['date'] ?? 0) ?: time()],
        );

        $points = array_map(static fn (array $p): array => [
            'title' => (string) $p['title'],
            'lat' => (float) $p['lat'],
            'lng' => (float) $p['lng'],
        ], $points);

        // Länder der Reise: Ausgangsansicht der Karte, wenn es noch keinen Punkt mit Ort gibt
        $countries = StringUtil::deserialize(
            $this->connection->fetchOne('SELECT countries FROM tl_trip WHERE id = ?', [(int) ($record['pid'] ?? 0)]),
            true,
        );

        $lang = str_starts_with((string) ($GLOBALS['TL_LANGUAGE'] ?? 'de'), 'de') ? 'de' : 'en';

        return \sprintf(
            '<div class="widget clr"><link rel="stylesheet" href="%s"><script src="%s" defer></script><trip-location-picker data-points="%s" data-countries="%s" data-lang="%s"></trip-location-picker></div>',
            htmlspecialchars($this->asset('location-picker.css')),
            htmlspecialchars($this->asset('location-picker.js')),
            htmlspecialchars(json_encode($points, JSON_THROW_ON_ERROR)),
            htmlspecialchars(json_encode(array_values($countries), JSON_THROW_ON_ERROR)),
            $lang,
        );
    }

    /**
     * Asset-URL mit Änderungszeitpunkt, damit Browser nach Updates nicht die alte Datei behalten.
     */
    private function asset(string $file): string
    {
        $path = \dirname(__DIR__, 3).'/public/'.$file;

        return $this->packages->getUrl($file, 'reisetagebuch').'?v='.(is_file($path) ? filemtime($path) : '0');
    }

    /**
     * Ein neuer Reisepunkt startet direkt mit einem Text-Element für den Bericht.
     */
    #[AsCallback(table: 'tl_trip_point', target: 'config.oncreate')]
    public function addStarterTextElement(string $table, int|string $insertId): void
    {
        $this->connection->insert('tl_content', [
            'pid' => (int) $insertId,
            'ptable' => 'tl_trip_point',
            'sorting' => 128,
            'tstamp' => time(),
            'type' => 'text',
        ]);
    }
}
