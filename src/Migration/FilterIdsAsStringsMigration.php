<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Migration;

use Contao\CoreBundle\Migration\AbstractMigration;
use Contao\CoreBundle\Migration\MigrationResult;
use Doctrine\DBAL\Connection;

/**
 * Abgeleitete Filterfelder der Reisen (filterTypes, filterCompanions) als Strings serialisieren,
 * damit Contaos Backend-Filter sie findet (LIKE '%"3"%'). Frühere Versionen schrieben Zahlen.
 */
class FilterIdsAsStringsMigration extends AbstractMigration
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function shouldRun(): bool
    {
        $schema = $this->connection->createSchemaManager();

        if (!$schema->tablesExist(['tl_trip']) || !isset($schema->listTableColumns('tl_trip')['filtercompanions'])) {
            return false;
        }

        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM tl_trip WHERE filterTypes REGEXP 'i:[0-9]+;i:[0-9]+;' OR filterCompanions REGEXP 'i:[0-9]+;i:[0-9]+;'") > 0;
    }

    public function run(): MigrationResult
    {
        $rows = $this->connection->fetchAllAssociative('SELECT id, filterTypes, filterCompanions FROM tl_trip');

        foreach ($rows as $row) {
            $update = [];

            foreach (['filterTypes', 'filterCompanions'] as $field) {
                $ids = @unserialize((string) $row[$field], ['allowed_classes' => false]);

                if (\is_array($ids)) {
                    $update[$field] = serialize(array_map('strval', array_values($ids)));
                }
            }

            if ($update) {
                $this->connection->update('tl_trip', $update, ['id' => $row['id']]);
            }
        }

        return $this->createResult(true, 'Filterfelder der Reisen als Strings gespeichert.');
    }
}
