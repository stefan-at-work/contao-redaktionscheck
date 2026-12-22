<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class DuplicatePageTitleCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'duplicate_page_title';
    }

    public function getSeverity(): Severity
    {
        return Severity::Review;
    }

    public function getCriteria(): array
    {
        return ['2.4.2'];
    }

    public function isConfirmable(): bool
    {
        return true;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            if ($item->sameTitleAs) {
                yield new Violation($item, self::describe($item->sameTitleAs), relatedPages: $item->sameTitleAs);
            }
        }
    }

    /**
     * @param array<int, string> $pages Titles by ID
     */
    public static function describe(array $pages): string
    {
        return implode(', ', array_map(static fn (string $title, int $id): string => \sprintf('%s (ID %d)', $title, $id), $pages, array_keys($pages)));
    }
}
