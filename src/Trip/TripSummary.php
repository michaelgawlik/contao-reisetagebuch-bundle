<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Trip;

/**
 * Aus den Reisepunkten abgeleitete Werte einer Reise.
 */
final readonly class TripSummary
{
    /**
     * @param list<string> $countries   ISO-Ländercodes in der Reihenfolge der Reise
     * @param int          $startDate   Zeitstempel des frühesten Punkts, 0 = noch keine Punkte
     * @param list<int>    $filterTypes      IDs der Reisearten für den Filter
     * @param list<int>    $filterCompanions IDs der Mitreisenden für den Filter
     */
    public function __construct(
        public array $countries,
        public int $startDate,
        public array $filterTypes,
        public array $filterCompanions = [],
    ) {
    }
}
