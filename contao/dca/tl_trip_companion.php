<?php

declare(strict_types=1);

use Contao\DataContainer;
use Contao\DC_Table;

/*
 * Mitreisende: global für alle Reisen angelegt, wiederverwendbar – nur Name und optionaler Profil-Link.
 */
$GLOBALS['TL_DCA']['tl_trip_companion'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'enableVersioning' => true,
        'markAsCopy' => 'name',
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'alias' => 'index',
            ],
        ],
    ],

    'list' => [
        'sorting' => [
            'mode' => DataContainer::MODE_SORTED,
            'fields' => ['name'],
            // einfache alphabetische Liste, ohne Gruppen-Überschriften (Contao-Option disableGrouping)
            'flag' => DataContainer::SORT_ASC,
            'disableGrouping' => true,
            'panelLayout' => 'search,limit',
            'defaultSearchField' => 'name',
        ],
        'label' => [
            'fields' => ['name', 'profileUrl'],
            'format' => '%s <span class="label-info">%s</span>',
        ],
        'operations' => ['edit', 'copy', 'delete', 'show'],
    ],

    'palettes' => [
        'default' => '{companion_legend},name,alias,profileUrl',
    ],

    'fields' => [
        'id' => [
            'sql' => ['type' => 'integer', 'unsigned' => true, 'autoincrement' => true],
        ],
        'tstamp' => [
            'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
        ],
        'name' => [
            'search' => true,
            'inputType' => 'text',
            'eval' => ['mandatory' => true, 'maxlength' => 255, 'tl_class' => 'w50'],
            'sql' => ['type' => 'string', 'length' => 255, 'default' => ''],
        ],
        'alias' => [
            'inputType' => 'text',
            'eval' => ['rgxp' => 'alias', 'doNotCopy' => true, 'unique' => true, 'maxlength' => 255, 'tl_class' => 'w50'],
            'sql' => ['type' => 'string', 'length' => 255, 'default' => '', 'platformOptions' => ['collation' => 'utf8mb4_bin']],
        ],
        'profileUrl' => [
            'inputType' => 'text',
            'eval' => ['rgxp' => 'url', 'decodeEntities' => true, 'maxlength' => 2048, 'tl_class' => 'clr'],
            'sql' => ['type' => 'string', 'length' => 2048, 'default' => ''],
        ],
    ],
];
