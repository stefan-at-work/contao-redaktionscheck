<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Cts;

use Contao\StringUtil;
use Doctrine\DBAL\Connection;

/**
 * Loads the definitions of the CTS elements from the element generator of
 * contao-themes-shop. Without this extension there are none.
 *
 * @phpstan-type Field array{group: int, name: string, type: string, html: bool, url: bool, extensions: string}
 * @phpstan-type Definition array{fields: array<string, Field>, labels: list<string>}
 */
class CtsDefinitions
{
    /** @var array<string, Definition>|null */
    private array|null $definitions = null;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return Definition|null
     */
    public function get(string $type): array|null
    {
        return ($this->definitions ??= $this->load())[$type] ?? null;
    }

    /**
     * @return array<string, Definition>
     */
    private function load(): array
    {
        if (!$this->connection->createSchemaManager()->tablesExist(['tl_ctscategories', 'tl_ctselements', 'tl_ctsgroup', 'tl_ctsfields'])) {
            return [];
        }

        $definitions = [];

        // The element generator uses the same conditions
        $rows = $this->connection->iterateAssociative(<<<'SQL'
            SELECT e.palettename, e.backendlabelfield, f.pid, f.fieldname, f.type, f.rte, f.allowHtml, f.pagepicker, f.extensions
            FROM tl_ctscategories c
            JOIN tl_ctselements e ON e.pid = c.id
            JOIN tl_ctsgroup g ON g.pid = e.id
            JOIN tl_ctsfields f ON f.pid = g.id
            WHERE c.published = 1 AND e.published = 1
            ORDER BY e.sorting, e.id, g.sorting, g.id, f.sorting, f.id
            SQL);

        foreach ($rows as $row) {
            $type = (string) $row['palettename'];
            $name = (string) $row['fieldname'];

            $definitions[$type] ??= [
                'fields' => [],
                'labels' => array_values(array_filter(StringUtil::deserialize($row['backendlabelfield'], true), is_string(...))),
            ];

            // Fields with the same name share their value
            $definitions[$type]['fields'][$name] ??= [
                'group' => (int) $row['pid'],
                'name' => $name,
                'type' => (string) $row['type'],
                'html' => $row['rte'] || $row['allowHtml'],
                'url' => (bool) $row['pagepicker'],
                'extensions' => (string) $row['extensions'],
            ];
        }

        return $definitions;
    }
}
