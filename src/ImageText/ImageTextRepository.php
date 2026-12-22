<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\ImageText;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use StefanAtWork\RedaktionscheckBundle\Content\Text;

/**
 * Remembers the texts of the images, because their recognition takes a while.
 */
class ImageTextRepository
{
    private const MAX_LENGTH = 1000;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<string, string|null> The texts by hash, null if the image is still to be searched
     */
    public function findAll(): array
    {
        return $this->connection->fetchAllKeyValue('SELECT hash, text FROM tl_redaktionscheck_image');
    }

    /**
     * @return array<string, string> The paths of the images still to be searched by hash
     */
    public function findPending(): array
    {
        return $this->connection->fetchAllKeyValue('SELECT hash, path FROM tl_redaktionscheck_image WHERE text IS NULL ORDER BY id');
    }

    /**
     * @param array<string, string> $paths The paths of all images in use by hash
     */
    public function replaceAll(array $paths): void
    {
        $known = $this->findAll();

        $this->connection->transactional(static function (Connection $connection) use ($paths, $known): void {
            foreach (array_chunk(array_keys(array_diff_key($known, $paths)), 500) as $hashes) {
                $connection->executeStatement('DELETE FROM tl_redaktionscheck_image WHERE hash IN (?)', [$hashes], [ArrayParameterType::STRING]);
            }

            foreach (array_diff_key($paths, $known) as $hash => $path) {
                $connection->executeStatement('INSERT IGNORE INTO tl_redaktionscheck_image (tstamp, hash, path) VALUES (?, ?, ?)', [time(), $hash, $path]);
            }
        });
    }

    public function saveText(string $hash, string $text): void
    {
        $text = Text::excerpt(Text::squish(mb_scrub($text)), self::MAX_LENGTH);

        $this->connection->update('tl_redaktionscheck_image', ['tstamp' => time(), 'text' => $text], ['hash' => $hash]);
    }
}
