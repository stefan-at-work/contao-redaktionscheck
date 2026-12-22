<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

/**
 * WCAG does not define a minimum font size, so this is only a recommendation.
 */
final class SmallTextCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'small_text';
    }

    public function getSeverity(): Severity
    {
        return Severity::Review;
    }

    public function getCriteria(): array
    {
        return [];
    }

    public function isConfirmable(): bool
    {
        return true;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            foreach ($item->smallText as $excerpt) {
                yield new Violation($item, $excerpt);
            }
        }
    }
}
