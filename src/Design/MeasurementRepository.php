<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Design;

use Doctrine\DBAL\Connection;

class MeasurementRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function save(Measurement $measurement): void
    {
        $this->connection->transactional(static function (Connection $connection) use ($measurement): void {
            $connection->executeStatement('DELETE FROM tl_redaktionscheck_measurement');
            $connection->insert('tl_redaktionscheck_measurement', ['tstamp' => time(), 'result' => $measurement->toJson()]);
        });
    }

    /**
     * @return array{tstamp: int, result: Measurement}|null
     */
    public function find(): array|null
    {
        $row = $this->connection->fetchAssociative('SELECT tstamp, result FROM tl_redaktionscheck_measurement ORDER BY id DESC LIMIT 1');

        return $row ? ['tstamp' => (int) $row['tstamp'], 'result' => Measurement::fromJson((string) $row['result'])] : null;
    }
}
