<?php

declare(strict_types=1);

use Contao\BackendUser;
use Contao\DataContainer;
use Contao\DC_Table;
use Contao\System;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;

System::loadLanguageFile('tl_content');

/*
 * Reisepunkt. Trägt alle Infos: Ort, Zeit, Medien, Mitreisende. Der Bericht liegt als
 * Inhaltselemente in tl_content (ptable = tl_trip_point).
 *
 * Hinweis: Ort, Bilder, Videos und Mitreisende bekommen im nächsten Schritt eigene
 * Widgets (Karte, Upload mit Aufnahmezeit, Tag-Eingabe). Hier zunächst Standardfelder.
 */
$GLOBALS['TL_DCA']['tl_trip_point'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'ptable' => 'tl_trip',
        'ctable' => ['tl_content'],
        'switchToEdit' => true,
        'enableVersioning' => true,
        'markAsCopy' => 'title',
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'tstamp' => 'index',
                'alias' => 'index',
                'pid,published,date' => 'index',
            ],
        ],
    ],

    'list' => [
        'sorting' => [
            'mode' => DataContainer::MODE_PARENT,
            'fields' => ['date'],
            'headerFields' => ['title', 'status', 'startDate', 'published'],
            'panelLayout' => 'filter;search,limit',
            'defaultSearchField' => 'title',
        ],
        'label' => [
            'fields' => ['title', 'date'],
            'format' => '%s <span class="label-info">[%s]</span>',
        ],
        'operations' => [
            'edit',
            'children',
            'copy',
            'cut',
            'split' => [
                'href' => 'key=split',
                'icon' => 'cut.svg',
            ],
            'delete',
            'toggle' => [
                'href' => 'act=toggle&field=published',
                'icon' => 'visible.svg',
                'primary' => true,
                'showInHeader' => true,
            ],
            'show',
        ],
    ],

    'palettes' => [
        'default' => '{location_legend},locationPicker,lat,lng,place,address,country,countryManual;{title_legend},date,title,alias,author;{media_legend},mediaUpload,media,videoPosters,mediaSortBy,videoLinks;{companion_legend},companions;{extra_legend:hide},markers,types,gpx;{publish_legend},published',
    ],

    'fields' => [
        'id' => [
            'sql' => ['type' => 'integer', 'unsigned' => true, 'autoincrement' => true],
        ],
        'pid' => [
            'foreignKey' => 'tl_trip.title',
            'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
            'relation' => ['type' => 'belongsTo', 'load' => 'lazy'],
        ],
        'tstamp' => [
            'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
        ],
        'date' => [
            'default' => static fn () => time(),
            'filter' => true,
            'sorting' => true,
            'flag' => DataContainer::SORT_DAY_BOTH,
            'inputType' => 'text',
            'eval' => ['rgxp' => 'datim', 'mandatory' => true, 'doNotCopy' => true, 'datepicker' => true, 'tl_class' => 'w50 wizard'],
            'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
        ],
        'title' => [
            'search' => true,
            'inputType' => 'text',
            'eval' => ['mandatory' => true, 'maxlength' => 255, 'tl_class' => 'w50'],
            'sql' => ['type' => 'string', 'length' => 255, 'default' => ''],
        ],
        'alias' => [
            'search' => true,
            'inputType' => 'text',
            'eval' => ['rgxp' => 'alias', 'doNotCopy' => true, 'unique' => true, 'maxlength' => 255, 'tl_class' => 'w50'],
            'sql' => ['type' => 'string', 'length' => 255, 'default' => '', 'platformOptions' => ['collation' => 'utf8mb4_bin']],
        ],
        'author' => [
            'default' => static fn () => BackendUser::getInstance()->id,
            'filter' => true,
            'inputType' => 'select',
            'foreignKey' => 'tl_user.name',
            'eval' => ['doNotCopy' => true, 'chosen' => true, 'includeBlankOption' => true, 'tl_class' => 'w50'],
            'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
            'relation' => ['type' => 'hasOne', 'load' => 'lazy'],
        ],
        // Orts-Widget (Karte, Suche, Koordinaten, Standort) – schreibt in lat, lng, place, address, country
        'locationPicker' => [
            'exclude' => false,
        ],
        'lat' => [
            'inputType' => 'text',
            'eval' => ['mandatory' => true, 'rgxp' => 'digit', 'maxlength' => 12, 'tl_class' => 'w50'],
            'sql' => ['type' => 'decimal', 'precision' => 10, 'scale' => 7, 'notnull' => false],
        ],
        'lng' => [
            'inputType' => 'text',
            'eval' => ['mandatory' => true, 'rgxp' => 'digit', 'maxlength' => 12, 'tl_class' => 'w50'],
            'sql' => ['type' => 'decimal', 'precision' => 10, 'scale' => 7, 'notnull' => false],
        ],
        'place' => [
            'search' => true,
            'inputType' => 'text',
            'eval' => ['maxlength' => 255, 'tl_class' => 'w50'],
            'sql' => ['type' => 'string', 'length' => 255, 'default' => ''],
        ],
        'address' => [
            'inputType' => 'text',
            'eval' => ['maxlength' => 255, 'tl_class' => 'w50'],
            'sql' => ['type' => 'string', 'length' => 255, 'default' => ''],
        ],
        'country' => [
            'filter' => true,
            'inputType' => 'select',
            'options_callback' => static fn () => System::getContainer()->get('contao.intl.countries')->getCountries(),
            'eval' => ['includeBlankOption' => true, 'tl_class' => 'w50'],
            'sql' => ['type' => 'string', 'length' => 8, 'default' => ''],
        ],
        // Gesetzt, wenn das Land von Hand korrigiert wurde – dann überschreibt die Automatik es nicht.
        'countryManual' => [
            'inputType' => 'checkbox',
            'eval' => ['tl_class' => 'w50 m12'],
            'sql' => ['type' => 'boolean', 'default' => false],
        ],
        // Fotos und Videos gleich behandelt: eine Auswahl, eine Reihenfolge (wie Contaos Galerie + Player)
        'media' => [
            'inputType' => 'fileTree',
            'eval' => ['multiple' => true, 'fieldType' => 'checkbox', 'filesOnly' => true, 'isSortable' => true, 'extensions' => '%contao.image.valid_extensions%', 'tl_class' => 'clr'], // kein isGallery: der Galerie-Modus blendet Videos aus. + Videoformate, siehe TripPointFormListener::addVideoExtensions()
            'sql' => ['type' => 'blob', 'length' => AbstractMySQLPlatform::LENGTH_LIMIT_BLOB, 'notnull' => false],
        ],
        // Reihenfolge der Fotos & Videos: nach Aufnahmezeit, bis von Hand sortiert wird
        'mediaSortBy' => [
            'inputType' => 'select',
            'options' => ['captured', 'custom'],
            'reference' => &$GLOBALS['TL_LANG']['tl_trip_point']['mediaSortByOptions'],
            'eval' => ['tl_class' => 'w50 clr'],
            'sql' => ['type' => 'string', 'length' => 16, 'default' => 'captured'],
        ],
        // Fotos & Videos direkt hochladen, z. B. vom Smartphone (Contao-Upload-Feld, mehrere Dateien).
        // Kein eigener Datenbankwert: die Dateien wandern in den Ordner des Punkts und landen in „media“.
        'mediaUpload' => [
            'inputType' => 'tripMediaUpload',
            'eval' => ['tl_class' => 'clr'],
        ],
        // Vorschaubilder der Videos: werden beim Öffnen im Browser erzeugt (siehe video-poster.js)
        'videoPosters' => [
            'exclude' => false,
        ],
        // Optional: Links zu Videos (YouTube, Vimeo, PeerTube …) – Liste mit beliebig vielen Zeilen, sortierbar
        'videoLinks' => [
            'inputType' => 'rowWizard',
            'fields' => [
                'url' => [
                    'label' => &$GLOBALS['TL_LANG']['tl_trip_point']['videoLinkUrl'],
                    'inputType' => 'text',
                    'eval' => ['rgxp' => 'url', 'decodeEntities' => true, 'maxlength' => 2048],
                ],
                'title' => [
                    'label' => &$GLOBALS['TL_LANG']['tl_trip_point']['videoLinkTitle'],
                    'inputType' => 'text',
                    'eval' => ['maxlength' => 255],
                ],
            ],
            'eval' => ['tl_class' => 'clr'],
            'sql' => ['type' => 'text', 'notnull' => false],
        ],
        'companions' => [
            'filter' => true,
            'inputType' => 'select',
            'foreignKey' => 'tl_trip_companion.name',
            'eval' => ['multiple' => true, 'chosen' => true, 'tl_class' => 'clr wizard'],
            'sql' => ['type' => 'blob', 'length' => AbstractMySQLPlatform::LENGTH_LIMIT_BLOB, 'notnull' => false],
            'relation' => ['type' => 'hasMany', 'load' => 'lazy'],
        ],
        // Leer = Reiseart der Reise gilt. Gefüllt = dieser Punkt weicht ab.
        'types' => [
            'filter' => true,
            'inputType' => 'checkbox',
            'foreignKey' => 'tl_trip_type.title',
            'eval' => ['multiple' => true, 'tl_class' => 'clr'],
            'sql' => ['type' => 'blob', 'length' => AbstractMySQLPlatform::LENGTH_LIMIT_BLOB, 'notnull' => false],
            'relation' => ['type' => 'hasMany', 'load' => 'lazy'],
        ],
        // „Weg hierher“: verfeinert nur die Linie auf der Karte und liefert das Höhenprofil.
        'gpx' => [
            'inputType' => 'fileTree',
            'eval' => ['fieldType' => 'radio', 'filesOnly' => true, 'extensions' => 'gpx', 'tl_class' => 'clr'],
            'sql' => ['type' => 'binary', 'length' => 16, 'fixed' => true, 'notnull' => false],
        ],
        // Eigene Marker auf der Karte (z. B. Zeltplatz, Panne): Position + Beschriftung.
        // Position per Klick in die Karte („Eigenen Marker setzen“) oder als Koordinaten.
        'markers' => [
            'inputType' => 'rowWizard',
            'fields' => [
                'lat' => [
                    'label' => &$GLOBALS['TL_LANG']['tl_trip_point']['markerLat'],
                    'inputType' => 'text',
                    'eval' => ['rgxp' => 'digit', 'maxlength' => 16],
                ],
                'lng' => [
                    'label' => &$GLOBALS['TL_LANG']['tl_trip_point']['markerLng'],
                    'inputType' => 'text',
                    'eval' => ['rgxp' => 'digit', 'maxlength' => 16],
                ],
                'label' => [
                    'label' => &$GLOBALS['TL_LANG']['tl_trip_point']['markerLabel'],
                    'inputType' => 'text',
                    'eval' => ['maxlength' => 255],
                ],
            ],
            'eval' => ['tl_class' => 'clr'],
            'sql' => ['type' => 'blob', 'length' => AbstractMySQLPlatform::LENGTH_LIMIT_BLOB, 'notnull' => false],
        ],
        'published' => [
            'toggle' => true,
            'filter' => true,
            'inputType' => 'checkbox',
            'eval' => ['doNotCopy' => true],
            'sql' => ['type' => 'boolean', 'default' => false],
        ],
    ],
];
