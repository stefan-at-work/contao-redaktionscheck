<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class EmptyHeadingCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'empty_heading';
    }

    public function getSeverity(): Severity
    {
        return Severity::Error;
    }

    public function getCriteria(): array
    {
        return ['1.3.1'];
    }

    public function isConfirmable(): bool
    {
        return false;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            foreach ($item->headings as $heading) {
                if ('' === $heading->text) {
                    yield new Violation($item, 'h'.$heading->level);
                }
            }
        }
    }
}
