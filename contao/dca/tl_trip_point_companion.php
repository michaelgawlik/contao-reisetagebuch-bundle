<?php

declare(strict_types=1);

/*
 * Verknüpfung Reisepunkt ↔ Mitreisende (für Filter, aus tl_trip_point.companions synchronisiert).
 * Reine Datentabelle ohne Backend-Ansicht; gepflegt wird sie vom TripUpdater.
 */
$GLOBALS['TL_DCA']['tl_trip_point_companion'] = [
    'config' => [
        'sql' => [
            'keys' => [
                'point_id,companion_id' => 'primary',
                'companion_id' => 'index',
            ],
        ],
    ],
    'fields' => [
        'point_id' => [
            'sql' => ['type' => 'integer', 'unsigned' => true],
        ],
        'companion_id' => [
            'sql' => ['type' => 'integer', 'unsigned' => true],
        ],
    ],
];
