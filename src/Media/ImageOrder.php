<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Media;

/**
 * Reihenfolge der Bilder eines Reisepunkts nach Aufnahmezeit.
 *
 * - Bilder mit Aufnahmezeit zuerst, aufsteigend; gleiche Zeit → Dateiname (natürlich sortiert).
 * - Bilder ohne Aufnahmezeit danach, nach Dateiname.
 */
final class ImageOrder
{
    /**
     * @template T
     *
     * @param list<array{key: T, name: string, captured: int|null}> $images
     *
     * @return list<T>
     */
    public static function byCaptureTime(array $images): array
    {
        usort($images, static function (array $a, array $b): int {
            $hasA = null !== $a['captured'];
            $hasB = null !== $b['captured'];

            if ($hasA !== $hasB) {
                return $hasA ? -1 : 1;
            }

            return ($hasA ? $a['captured'] <=> $b['captured'] : 0) ?: strnatcasecmp($a['name'], $b['name']);
        });

        return array_map(static fn (array $image) => $image['key'], $images);
    }
}
