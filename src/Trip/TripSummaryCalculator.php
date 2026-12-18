<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Trip;

/**
 * Berechnet die abgeleiteten Werte einer Reise – ohne Datenbank, damit es testbar bleibt.
 *
 * Regeln:
 * - Länder: alle Länder der veröffentlichten Punkte, in der Reihenfolge der Reise, ohne Doppelte.
 *   Punkte ohne Land (z. B. auf dem Meer) zählen nicht.
 * - Beginn: Datum des frühesten Punkts (auch Entwürfe – das Backend sortiert danach). 0 = keine Punkte.
 * - Filter-Reisearten: Reisearten der Reise ∪ abweichende Reisearten der veröffentlichten Punkte.
 * - Filter-Mitreisende: Mitreisende der Reise ∪ Mitreisende der veröffentlichten Punkte.
 */
final class TripSummaryCalculator
{
    /**
     * @param list<int>                                                                                              $tripTypes
     * @param list<array{published: bool, country: string, date: int, types: list<int>, companions?: list<int>}> $points
     * @param list<int>                                                                                              $tripCompanions
     */
    public function calculate(array $tripTypes, array $points, array $tripCompanions = []): TripSummary
    {
        usort($points, static fn (array $a, array $b): int => $a['date'] <=> $b['date']);

        $countries = [];
        $types = array_map(intval(...), $tripTypes);
        $companions = array_map(intval(...), $tripCompanions);
        $startDate = 0;

        foreach ($points as $point) {
            if ($point['date'] > 0 && (0 === $startDate || $point['date'] < $startDate)) {
                $startDate = $point['date'];
            }

            if (!$point['published']) {
                continue;
            }

            $country = strtoupper(trim($point['country']));

            if ('' !== $country && !\in_array($country, $countries, true)) {
                $countries[] = $country;
            }

            foreach ($point['types'] as $type) {
                $types[] = (int) $type;
            }

            foreach ($point['companions'] ?? [] as $companion) {
                $companions[] = (int) $companion;
            }
        }

        return new TripSummary($countries, $startDate, self::ids($types), self::ids($companions));
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private static function ids(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
        sort($ids);

        return $ids;
    }
}
