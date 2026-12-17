<?php

declare(strict_types=1);

/*
 * Verknüpfung Reisepunkt ↔ abweichende Reiseart (aus tl_trip_point.types synchronisiert).
 * Reine Datentabelle ohne Backend-Ansicht; gepflegt wird sie vom TripUpdater.
 */
$GLOBALS['TL_DCA']['tl_trip_point_trip_type'] = [
    'config' => [
        'sql' => [
            'keys' => [
                'point_id,type_id' => 'primary',
                'type_id' => 'index',
            ],
        ],
    ],
    'fields' => [
        'point_id' => [
            'sql' => ['type' => 'integer', 'unsigned' => true],
        ],
        'type_id' => [
            'sql' => ['type' => 'integer', 'unsigned' => true],
        ],
    ],
];
