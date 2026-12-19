<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Contao\Folder;
use Contao\Image;
use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use MichaelGawlik\ReisetagebuchBundle\Security\TripPermissions;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Asset\Packages;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\RouterInterface;

/**
 * Bedienung des Reisepunkt-Formulars: Orts-Widget und Start mit einem Text-Element.
 */
class TripPointFormListener
{
    public const VIDEO_EXTENSIONS = ['mp4', 'm4v', 'mov', 'webm'];

    public function __construct(
        private readonly Connection $connection,
        private readonly Packages $packages,
        private readonly RouterInterface $router,
        private readonly Security $security,
        #[Autowire('%contao.image.valid_extensions%')]
        private readonly array $imageExtensions,
    ) {
    }

    /**
     * „Fotos & Videos“: Bildformate aus der Contao-Konfiguration plus gängige Videoformate.
     * Wie im Contao-Core (tl_content) werden die Endungen per Callback gesetzt.
     */
    #[AsCallback(table: 'tl_trip_point', target: 'config.onload')]
    public function addVideoExtensions(): void
    {
        // Platzhalter = Feldname: Auf dem Handy stehen die Listenfelder untereinander, ohne Kopfzeile
        foreach (['markers', 'videoLinks'] as $list) {
            foreach ($GLOBALS['TL_DCA']['tl_trip_point']['fields'][$list]['fields'] ?? [] as $name => $field) {
                $label = $field['label'][0] ?? null;

                if (\is_string($label) && '' !== $label) {
                    $GLOBALS['TL_DCA']['tl_trip_point']['fields'][$list]['fields'][$name]['eval']['placeholder'] = $label;
                }
            }
        }

        $GLOBALS['TL_DCA']['tl_trip_point']['fields']['media']['eval']['extensions'] = implode(',', array_unique([...$this->imageExtensions, ...self::VIDEO_EXTENSIONS]));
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
     * Vorschaubilder der eigenen Videos: listet die Videos der Galerie und lässt fehlende
     * Vorschaubilder im Browser erzeugen (<trip-video-posters>).
     */
    #[AsCallback(table: 'tl_trip_point', target: 'fields.videoPosters.input_field')]
    public function renderVideoPosters(DataContainer $dc): string
    {
        $uuids = StringUtil::deserialize($dc->getCurrentRecord()['media'] ?? null, true);
        $videos = [];

        foreach ($uuids as $uuid) {
            $file = $this->connection->fetchAssociative('SELECT uuid, path, extension, tripPoster FROM tl_files WHERE uuid = ?', [$uuid]);

            if (false === $file || !\in_array(strtolower((string) $file['extension']), self::VIDEO_EXTENSIONS, true)) {
                continue;
            }

            $poster = $file['tripPoster'] ? $this->connection->fetchOne('SELECT path FROM tl_files WHERE uuid = ?', [$file['tripPoster']]) : null;

            $videos[] = [
                'uuid' => StringUtil::binToUuid($file['uuid']),
                'name' => basename((string) $file['path']),
                'url' => '/'.implode('/', array_map('rawurlencode', explode('/', (string) $file['path']))),
                'public' => (new Folder(\dirname((string) $file['path'])))->isUnprotected(),
                'poster' => $poster ? '/'.implode('/', array_map('rawurlencode', explode('/', (string) $poster))) : null,
            ];
        }

        if (!$videos) {
            return '';
        }

        [$label, $help] = $GLOBALS['TL_LANG']['tl_trip_point']['videoPosters'] ?? ['Vorschaubilder', ''];

        return \sprintf(
            '<div class="widget clr"><h3>%s</h3><script src="%s" defer></script><style>.tvp{list-style:none;margin:.25rem 0;padding:0;display:grid;gap:.5rem}.tvp-row{display:flex;align-items:center;gap:.625rem}.tvp-choice{margin:.375rem 0 0 6.625rem}.tvp-frames{display:flex;gap:.375rem;flex-wrap:wrap;margin:.25rem 0}.tvp-frame{padding:0;border:.125rem solid transparent;border-radius:.25rem;background:none;cursor:pointer;width:10rem;aspect-ratio:16/9;overflow:hidden}.tvp-frame:hover{border-color:#f47c00}.tvp-frame img{width:100%%;height:100%%;object-fit:cover}.tvp-own{display:inline-block;cursor:pointer}.tvp-thumb{width:6rem;height:3.375rem;display:grid;place-items:center;border-radius:.25rem;background:rgb(128 128 128/.2);overflow:hidden}.tvp-thumb img{width:100%%;height:100%%;object-fit:cover}.tvp-state{opacity:.7;font-size:.9em}.tvp li.is-done .tvp-state{color:#3a8a4f;opacity:1}.tvp li.is-failed .tvp-state{color:#c33;opacity:1}</style><trip-video-posters data-videos="%s" data-point="%d" data-endpoint="%s" data-lang="%s"></trip-video-posters><p class="tl_help tl_tip">%s</p></div>',
            StringUtil::specialchars($label),
            htmlspecialchars($this->asset('video-poster.js')),
            htmlspecialchars(json_encode($videos, JSON_THROW_ON_ERROR)),
            (int) $dc->id,
            htmlspecialchars($this->router->generate('reisetagebuch_video_poster')),
            str_starts_with((string) ($GLOBALS['TL_LANGUAGE'] ?? 'de'), 'de') ? 'de' : 'en',
            StringUtil::specialchars($help),
        );
    }

    /**
     * Stift-Symbol neben „Mitreisende“: öffnet die Verwaltung der Mitreisenden im Popup –
     * wie Contao es neben Modul- und Formularauswahl macht.
     */
    #[AsCallback(table: 'tl_trip_point', target: 'fields.companions.wizard')]
    #[AsCallback(table: 'tl_trip', target: 'fields.companions.wizard')]
    public function companionsWizard(): string
    {
        if (!$this->security->isGranted(TripPermissions::USER_CAN_ACCESS_COMPANIONS)) {
            return '';
        }

        $title = $GLOBALS['TL_LANG']['tl_trip_point']['editCompanions'] ?? 'Mitreisende';
        $href = $this->router->generate('contao_backend', ['do' => 'trip_companions', 'popup' => '1', 'nb' => '1']);

        return ' <a href="'.StringUtil::specialcharsUrl($href).'" onclick="Backend.openModalIframe({\'title\':\''.StringUtil::specialchars(str_replace(['\\', "'"], ['\\\\', "\\'"], $title)).'\',\'url\':this.href});return false">'.Image::getHtml('edit.svg', $title).'</a>';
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
