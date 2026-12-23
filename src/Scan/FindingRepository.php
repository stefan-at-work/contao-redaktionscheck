<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Scan;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use StefanAtWork\RedaktionscheckBundle\Check\CheckRegistry;

class FindingRepository
{
    public function __construct(
        private readonly Connection $connection,
        private readonly CheckRegistry $checks,
    ) {
    }

    /**
     * @param list<array<string, int|string>> $rows
     * @param array<string, string>           $renamed New fingerprints by those of version 1.1.1 and older, so that
     *                                                 the confirmations stay valid
     */
    public function replaceAll(array $rows, ScanResult $result, array $renamed = []): void
    {
        $this->connection->transactional(static function (Connection $connection) use ($rows, $result, $renamed): void {
            $confirmed = $renamed ? $connection->fetchFirstColumn('SELECT fingerprint FROM tl_redaktionscheck_confirmation') : [];

            foreach (array_intersect_key($renamed, array_flip($confirmed)) as $old => $new) {
                $connection->update('tl_redaktionscheck_confirmation', ['fingerprint' => $new], ['fingerprint' => $old]);
            }

            $connection->executeStatement('DELETE FROM tl_redaktionscheck_finding');

            foreach ($rows as $row) {
                $connection->insert('tl_redaktionscheck_finding', $row);
            }

            $connection->executeStatement('DELETE FROM tl_redaktionscheck_run');
            $connection->insert('tl_redaktionscheck_run', ['tstamp' => time(), 'subjects' => $result->subjects, 'items' => $result->items]);
        });
    }

    /**
     * @return list<array<string, mixed>> The findings in the order of the scan
     */
    public function findAll(): array
    {
        $findings = $this->connection->fetchAllAssociative(
            'SELECT f.*, c.tstamp AS confirmedAt, c.username AS confirmedBy
            FROM tl_redaktionscheck_finding f
            LEFT JOIN tl_redaktionscheck_confirmation c ON c.fingerprint = f.fingerprint
            ORDER BY f.id',
        );

        // Until the next scan there may be findings of checks that have been removed
        return array_values(array_filter($findings, fn (array $finding): bool => null !== $this->checks->get($finding['checkId'])));
    }

    /**
     * Adds the information whether the record or the file has been edited since the
     * last scan, because the finding may already be solved.
     *
     * @param list<array<string, mixed>> $findings
     *
     * @return list<array<string, mixed>>
     */
    public function markEdited(array $findings, int $since): array
    {
        $records = [];

        foreach ($findings as $finding) {
            $records[$finding['itemTable']][] = (int) $finding['itemId'];
        }

        $edited = [];
        $schemaManager = $this->connection->createSchemaManager();

        foreach ($records as $table => $ids) {
            // The bundle may have been removed since the last scan
            if ($schemaManager->tablesExist([$table])) {
                $edited[$table] = array_flip($this->connection->fetchFirstColumn(
                    'SELECT id FROM '.$this->connection->quoteIdentifier($table).' WHERE id IN (?) AND tstamp > ?',
                    [array_values(array_unique($ids)), $since],
                    [ArrayParameterType::INTEGER, ParameterType::INTEGER],
                ));
            }
        }

        $files = array_values(array_unique(array_filter(array_column($findings, 'file'))));

        $editedFiles = $files ? array_flip($this->connection->fetchFirstColumn(
            'SELECT path FROM tl_files WHERE path IN (?) AND tstamp > ?',
            [$files, $since],
            [ArrayParameterType::STRING, ParameterType::INTEGER],
        )) : [];

        return array_map(
            static fn (array $finding): array => [
                ...$finding,
                'edited' => isset($edited[$finding['itemTable']][$finding['itemId']]) || isset($editedFiles[$finding['file'] ?? '']),
            ],
            $findings,
        );
    }

    /**
     * @return array{tstamp: int, subjects: int, items: int}|null
     */
    public function getLastRun(): array|null
    {
        $run = $this->connection->fetchAssociative('SELECT tstamp, subjects, items FROM tl_redaktionscheck_run ORDER BY id DESC LIMIT 1');

        return $run ? array_map(intval(...), $run) : null;
    }

    public function confirm(string $fingerprint, string $username): void
    {
        $this->reopen($fingerprint);
        $this->connection->insert('tl_redaktionscheck_confirmation', ['tstamp' => time(), 'fingerprint' => $fingerprint, 'username' => $username]);
    }

    public function reopen(string $fingerprint): void
    {
        $this->connection->delete('tl_redaktionscheck_confirmation', ['fingerprint' => $fingerprint]);
    }
}
