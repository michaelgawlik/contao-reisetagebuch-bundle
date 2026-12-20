<?php

declare(strict_types=1);

use Contao\DataContainer;
use Contao\DC_Table;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;

/*
 * Reise. Länder, Beginn und Filter-Reisearten werden aus den Reisepunkten abgeleitet
 * (siehe TripUpdater) und sind im Backend nicht editierbar.
 */
$GLOBALS['TL_DCA']['tl_trip'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'ctable' => ['tl_trip_point'],
        'switchToEdit' => true,
        'enableVersioning' => true,
        'markAsCopy' => 'title',
        'userRoot' => 'trips',
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'tstamp' => 'index',
                'alias' => 'index',
                'published,startDate' => 'index',
            ],
        ],
    ],

    'list' => [
        'sorting' => [
            'mode' => DataContainer::MODE_SORTED,
            'fields' => ['startDate DESC'],
            'flag' => DataContainer::SORT_YEAR_DESC,
            'panelLayout' => 'filter;search,limit',
            'defaultSearchField' => 'title',
        ],
        'label' => [
            'fields' => ['title'],
            'format' => '%s',
        ],
        'operations' => [
            // Status als Punkt: geplant · unterwegs · beendet – Klick schaltet weiter (wie das Auge bei „sichtbar“)
            'status' => [
                'href' => 'key=status',
                'icon' => 'bundles/reisetagebuch/icons/status-planned.svg',
                'primary' => true,
            ],
            'edit',
            'children',
            'copy',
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
        'default' => '{title_legend},title,alias,status;{teaser_legend},teaser,heroImage;{type_legend},types;{companion_legend},companions;{derived_legend:hide},countries,startDate,filterTypes,filterCompanions;{publish_legend},published',
    ],

    'fields' => [
        'id' => [
            'sql' => ['type' => 'integer', 'unsigned' => true, 'autoincrement' => true],
        ],
        'tstamp' => [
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
        'status' => [
            'filter' => true,
            'inputType' => 'select',
            'options' => ['planned', 'travelling', 'finished'],
            'reference' => &$GLOBALS['TL_LANG']['tl_trip']['statusOptions'],
            'eval' => ['tl_class' => 'w50'],
            'sql' => ['type' => 'string', 'length' => 16, 'default' => 'planned'],
        ],
        'teaser' => [
            'search' => true,
            'inputType' => 'textarea',
            'eval' => ['tl_class' => 'clr', 'rows' => 3],
            'sql' => ['type' => 'text', 'notnull' => false],
        ],
        'heroImage' => [
            'inputType' => 'fileTree',
            'eval' => ['fieldType' => 'radio', 'filesOnly' => true, 'isGallery' => true, 'extensions' => '%contao.image.valid_extensions%', 'tl_class' => 'clr'],
            'sql' => ['type' => 'binary', 'length' => 16, 'fixed' => true, 'notnull' => false],
        ],
        'types' => [
            'inputType' => 'checkbox',
            'foreignKey' => 'tl_trip_type.title',
            'eval' => ['multiple' => true, 'tl_class' => 'clr'],
            'sql' => ['type' => 'blob', 'length' => AbstractMySQLPlatform::LENGTH_LIMIT_BLOB, 'notnull' => false],
            'relation' => ['type' => 'hasMany', 'load' => 'lazy'],
        ],
        // Mitreisende der ganzen Reise (globale Liste tl_trip_companion). Punkte können eigene haben.
        'companions' => [
            'inputType' => 'select',
            'foreignKey' => 'tl_trip_companion.name',
            'eval' => ['multiple' => true, 'chosen' => true, 'tl_class' => 'clr wizard'],
            'sql' => ['type' => 'blob', 'length' => AbstractMySQLPlatform::LENGTH_LIMIT_BLOB, 'notnull' => false],
            'relation' => ['type' => 'hasMany', 'load' => 'lazy'],
        ],
        // Abgeleitet: Länder (ISO-Codes) aller veröffentlichten Punkte
        'countries' => [
            'inputType' => 'text',
            'eval' => ['readonly' => true, 'doNotCopy' => true, 'tl_class' => 'w50'],
            'sql' => ['type' => 'blob', 'length' => AbstractMySQLPlatform::LENGTH_LIMIT_BLOB, 'notnull' => false],
        ],
        // Abgeleitet: Datum des frühesten Punkts (0 = noch keine Punkte)
        'startDate' => [
            'sorting' => true,
            'flag' => DataContainer::SORT_YEAR_DESC,
            'inputType' => 'text',
            'eval' => ['rgxp' => 'datim', 'readonly' => true, 'doNotCopy' => true, 'tl_class' => 'w50'],
            'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
        ],
        // Abgeleitet: Reisearten der Reise ∪ abweichende Reisearten der veröffentlichten Punkte
        'filterTypes' => [
            'filter' => true,
            'inputType' => 'checkbox',
            'foreignKey' => 'tl_trip_type.title',
            'eval' => ['multiple' => true, 'disabled' => true, 'doNotCopy' => true, 'tl_class' => 'clr'],
            'sql' => ['type' => 'blob', 'length' => AbstractMySQLPlatform::LENGTH_LIMIT_BLOB, 'notnull' => false],
        ],
        // Abgeleitet: Mitreisende der Reise ∪ Mitreisende der veröffentlichten Punkte
        'filterCompanions' => [
            'filter' => true,
            'foreignKey' => 'tl_trip_companion.name',
            'eval' => ['multiple' => true, 'doNotCopy' => true],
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
