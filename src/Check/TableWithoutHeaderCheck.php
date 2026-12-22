<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class TableWithoutHeaderCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'table_without_header';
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
            foreach ($item->tablesWithoutHeader as $excerpt) {
                yield new Violation($item, $excerpt);
            }
        }
    }
}
