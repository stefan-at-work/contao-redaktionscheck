<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class UnlabelledGroupCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'unlabelled_group';
    }

    public function getSeverity(): Severity
    {
        return Severity::Review;
    }

    public function getCriteria(): array
    {
        return ['1.3.1', '3.3.2'];
    }

    public function isConfirmable(): bool
    {
        return true;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            foreach ($item->unlabelledGroups as $name) {
                yield new Violation($item, $name);
            }
        }
    }
}
