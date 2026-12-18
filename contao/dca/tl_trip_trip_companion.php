<?php

declare(strict_types=1);

/*
 * Verknüpfung Reise ↔ Mitreisende (aus tl_trip.companions synchronisiert).
 * Reine Datentabelle ohne Backend-Ansicht; gepflegt wird sie vom TripUpdater.
 */
$GLOBALS['TL_DCA']['tl_trip_trip_companion'] = [
    'config' => [
        'sql' => [
            'keys' => [
                'trip_id,companion_id' => 'primary',
                'companion_id' => 'index',
            ],
        ],
    ],
    'fields' => [
        'trip_id' => [
            'sql' => ['type' => 'integer', 'unsigned' => true],
        ],
        'companion_id' => [
            'sql' => ['type' => 'integer', 'unsigned' => true],
        ],
    ],
];
