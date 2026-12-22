<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Element;

class ElementReaders
{
    /**
     * @param iterable<ElementReaderInterface> $readers
     */
    public function __construct(private readonly iterable $readers = [])
    {
    }

    /**
     * @return list<string>
     */
    public function getColumns(): array
    {
        $columns = [];

        foreach ($this->readers as $reader) {
            array_push($columns, ...$reader->getColumns());
        }

        return array_values(array_unique($columns));
    }

    /**
     * @param array<string, mixed> $row
     */
    public function read(array $row, ElementContent $content): void
    {
        foreach ($this->readers as $reader) {
            if ($reader->supports((string) $row['type'])) {
                $reader->read($row, $content);
            }
        }
    }
}
