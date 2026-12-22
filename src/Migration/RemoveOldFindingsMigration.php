<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Migration;

use Contao\CoreBundle\Migration\AbstractMigration;
use Contao\CoreBundle\Migration\MigrationResult;
use Doctrine\DBAL\Connection;

/**
 * The findings of version 1.0.1 and older do not contain the files and pages that are
 * needed to check the permissions. The next scan creates them again, and confirmations
 * are stored separately.
 */
class RemoveOldFindingsMigration extends AbstractMigration
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function shouldRun(): bool
    {
        $schemaManager = $this->connection->createSchemaManager();

        if (!$schemaManager->tablesExist(['tl_redaktionscheck_finding', 'tl_redaktionscheck_run'])) {
            return false;
        }

        // The columns already exist if only the schema has been updated before
        $columns = $schemaManager->listTableColumns('tl_redaktionscheck_finding');
        $condition = isset($columns['sourcefiles'], $columns['relatedpages']) ? ' WHERE sourceFiles IS NULL OR relatedPages IS NULL' : '';

        return false !== $this->connection->fetchOne('SELECT id FROM tl_redaktionscheck_finding'.$condition.' LIMIT 1');
    }

    public function run(): MigrationResult
    {
        $this->connection->executeStatement('DELETE FROM tl_redaktionscheck_finding');
        $this->connection->executeStatement('DELETE FROM tl_redaktionscheck_run');

        return $this->createResult(true, 'The findings of the Redaktionscheck have been removed. Please run a new check.');
    }
}
