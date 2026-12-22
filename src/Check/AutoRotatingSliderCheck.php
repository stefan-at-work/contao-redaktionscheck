<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class AutoRotatingSliderCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'auto_rotating_slider';
    }

    public function getSeverity(): Severity
    {
        return Severity::Review;
    }

    public function getCriteria(): array
    {
        return ['2.2.2'];
    }

    public function isConfirmable(): bool
    {
        return true;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            if ($item->autoRotatingSlider) {
                yield new Violation($item, $item->label);
            }
        }
    }
}
