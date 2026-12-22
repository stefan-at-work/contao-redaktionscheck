<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class LowContrastCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'low_contrast';
    }

    public function getSeverity(): Severity
    {
        return Severity::Review;
    }

    public function getCriteria(): array
    {
        return ['1.4.3'];
    }

    public function isConfirmable(): bool
    {
        return true;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            foreach ($item->lowContrast as $excerpt) {
                yield new Violation($item, $excerpt);
            }
        }
    }
}
