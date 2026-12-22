<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Item;

final readonly class Violation
{
    /**
     * @param string             $excerpt      The affected content, shown to the editor. A confirmation
     *                                         is bound to it: if the content changes, the finding is
     *                                         open again.
     * @param string             $file         The path of the file whose metadata can solve the problem, if any
     * @param list<string>       $sourceFiles  Files whose content is described here. The finding is only shown to
     *                                         users who can access all of them.
     * @param array<int, string> $relatedPages The titles of other pages by ID. The excerpt is built from those the
     *                                         user can access.
     */
    public function __construct(
        public Item $item,
        public string $excerpt,
        public string $file = '',
        public array $sourceFiles = [],
        public array $relatedPages = [],
    ) {
    }
}
