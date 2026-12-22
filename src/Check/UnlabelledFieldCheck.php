<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

/**
 * A placeholder is no replacement for a label, because it disappears as soon as the
 * visitor starts typing.
 */
final class UnlabelledFieldCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'unlabelled_field';
    }

    public function getSeverity(): Severity
    {
        return Severity::Error;
    }

    public function getCriteria(): array
    {
        return ['1.3.1', '3.3.2'];
    }

    public function isConfirmable(): bool
    {
        return false;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            foreach ($item->unlabelledFields as $name) {
                yield new Violation($item, $name);
            }
        }
    }
}
