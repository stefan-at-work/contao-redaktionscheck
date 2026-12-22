<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Element;

/**
 * Makes the fields of custom content elements known to the checks.
 *
 * Implement this interface in your extension if its content elements have their own
 * fields. Services that implement it are registered automatically if autoconfiguration
 * is enabled, otherwise tag them with "redaktionscheck.element_reader".
 */
interface ElementReaderInterface
{
    /**
     * Returns the columns of tl_content the reader needs, except id, pid, ptable and type.
     * Columns that do not exist are ignored.
     *
     * @return list<string>
     */
    public function getColumns(): array;

    public function supports(string $type): bool;

    /**
     * Adds everything visitors can perceive to the content.
     *
     * The fields "headline", "text" and "addImage" of Contao are read anyway if they
     * are part of the palette.
     *
     * @param array<string, mixed> $row The record from tl_content
     */
    public function read(array $row, ElementContent $content): void;
}
