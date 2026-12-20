<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Trip;

use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Hält abgeleitete Felder der Reise und die Verknüpfungstabellen aktuell.
 *
 * Backend-Callbacks markieren betroffene Reisen nur als „schmutzig“. Aktualisiert wird einmal
 * am Ende der Anfrage (flush), wenn alle Änderungen in der Datenbank stehen – das deckt auch
 * Löschen, Verschieben und das Ein-/Ausblenden per Auge ab.
 */
class TripUpdater implements ResetInterface
{
    /** @var array<int, true> */
    private array $dirtyTrips = [];

    private bool $cleanupNeeded = false;

    public function __construct(
        private readonly Connection $connection,
        private readonly TripSummaryCalculator $calculator,
    ) {
    }

    public function markDirty(int $tripId): void
    {
        if ($tripId > 0) {
            $this->dirtyTrips[$tripId] = true;
        }
    }

    public function markPointDirty(int $pointId): void
    {
        $this->markDirty((int) $this->connection->fetchOne('SELECT pid FROM tl_trip_point WHERE id = ?', [$pointId]));
    }

    public function markCleanupNeeded(): void
    {
        $this->cleanupNeeded = true;
    }

    public function flush(): void
    {
        $trips = array_keys($this->dirtyTrips);
        $cleanup = $this->cleanupNeeded;
        $this->reset();

        foreach ($trips as $tripId) {
            $this->refresh($tripId);
        }

        if ($cleanup || [] !== $trips) {
            $this->removeOrphans();
        }
    }

    public function refresh(int $tripId): void
    {
        $trip = $this->connection->fetchAssociative('SELECT id, types, companions FROM tl_trip WHERE id = ?', [$tripId]);

        if (false === $trip) {
            return;
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, published, country, date, types, companions FROM tl_trip_point WHERE pid = ?',
            [$tripId],
        );

        $tripTypes = $this->ids($trip['types']);
        $tripCompanions = $this->ids($trip['companions']);
        $points = array_map(fn (array $row): array => [
            'published' => (bool) $row['published'],
            'country' => (string) $row['country'],
            'date' => (int) $row['date'],
            'types' => $this->ids($row['types']),
            'companions' => $this->ids($row['companions']),
        ], $rows);

        $summary = $this->calculator->calculate($tripTypes, $points, $tripCompanions);

        $this->connection->update('tl_trip', [
            'countries' => serialize($summary->countries),
            'startDate' => $summary->startDate,
            // als Strings serialisiert – so findet Contaos Backend-Filter sie (LIKE '%"3"%')
            'filterTypes' => serialize(array_map('strval', $summary->filterTypes)),
            'filterCompanions' => serialize(array_map('strval', $summary->filterCompanions)),
        ], ['id' => $tripId]);

        $this->replaceRelations('tl_trip_trip_type', 'trip_id', $tripId, 'type_id', $tripTypes);
        $this->replaceRelations('tl_trip_trip_companion', 'trip_id', $tripId, 'companion_id', $tripCompanions);

        foreach ($rows as $row) {
            $pointId = (int) $row['id'];
            $this->replaceRelations('tl_trip_point_companion', 'point_id', $pointId, 'companion_id', $this->ids($row['companions']));
            $this->replaceRelations('tl_trip_point_trip_type', 'point_id', $pointId, 'type_id', $this->ids($row['types']));
        }
    }

    public function reset(): void
    {
        $this->dirtyTrips = [];
        $this->cleanupNeeded = false;
    }

    /**
     * @param list<int> $ids
     */
    private function replaceRelations(string $table, string $ownerColumn, int $ownerId, string $targetColumn, array $ids): void
    {
        $this->connection->delete($table, [$ownerColumn => $ownerId]);

        foreach ($ids as $id) {
            $this->connection->insert($table, [$ownerColumn => $ownerId, $targetColumn => $id]);
        }
    }

    private function removeOrphans(): void
    {
        $this->connection->executeStatement('DELETE FROM tl_trip_trip_type WHERE trip_id NOT IN (SELECT id FROM tl_trip) OR type_id NOT IN (SELECT id FROM tl_trip_type)');
        $this->connection->executeStatement('DELETE FROM tl_trip_point_trip_type WHERE point_id NOT IN (SELECT id FROM tl_trip_point) OR type_id NOT IN (SELECT id FROM tl_trip_type)');
        $this->connection->executeStatement('DELETE FROM tl_trip_point_companion WHERE point_id NOT IN (SELECT id FROM tl_trip_point) OR companion_id NOT IN (SELECT id FROM tl_trip_companion)');
        $this->connection->executeStatement('DELETE FROM tl_trip_trip_companion WHERE trip_id NOT IN (SELECT id FROM tl_trip) OR companion_id NOT IN (SELECT id FROM tl_trip_companion)');
    }

    /**
     * @return list<int>
     */
    private function ids(mixed $value): array
    {
        $ids = array_map(intval(...), StringUtil::deserialize($value, true));

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }
}
