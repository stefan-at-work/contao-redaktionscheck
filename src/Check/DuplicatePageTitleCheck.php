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
                yield new Violation($item, implode(', ', $item->sameTitleAs));
            }
        }
    }
}
