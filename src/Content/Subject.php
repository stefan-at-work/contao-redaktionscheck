<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

/**
 * What a visitor perceives as one page: a page with its articles, a news item, an
 * event, a question or a form.
 */
final class Subject
{
    /** @var list<Item> */
    public array $items = [];

    /** The number of records that could not be read */
    public int $skipped = 0;

    /**
     * @param int    $parentId The record that decides about the permissions: the page
     *                         itself, the news archive, the calendar, the category or the
     *                         form itself
     * @param string $context  Root page, archive, calendar or category title
     */
    public function __construct(
        public readonly Area $area,
        public readonly int $id,
        public readonly int $parentId,
        public readonly string $title,
        public readonly string $context,
        public readonly bool $published,
    ) {
    }
}
