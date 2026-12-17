<?php

declare(strict_types=1);

/*
 * Verknüpfung Reise ↔ Reiseart (aus tl_trip.types synchronisiert).
 * Reine Datentabelle ohne Backend-Ansicht; gepflegt wird sie vom TripUpdater.
 */
$GLOBALS['TL_DCA']['tl_trip_trip_type'] = [
    'config' => [
        'sql' => [
            'keys' => [
                'trip_id,type_id' => 'primary',
                'type_id' => 'index',
            ],
        ],
    ],
    'fields' => [
        'trip_id' => [
            'sql' => ['type' => 'integer', 'unsigned' => true],
        ],
        'type_id' => [
            'sql' => ['type' => 'integer', 'unsigned' => true],
        ],
    ],
];
