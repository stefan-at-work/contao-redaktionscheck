<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class MultipleMainHeadingsCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'multiple_main_headings';
    }

    public function getSeverity(): Severity
    {
        return Severity::Review;
    }

    public function getCriteria(): array
    {
        return ['1.3.1'];
    }

    public function isConfirmable(): bool
    {
        return true;
    }

    public function check(Subject $subject): iterable
    {
        $found = false;

        foreach ($subject->items as $item) {
            foreach ($item->headings as $heading) {
                if (1 !== $heading->level || '' === $heading->text) {
                    continue;
                }

                if ($found) {
                    yield new Violation($item, $heading->text);
                }

                $found = true;
            }
        }
    }
}
