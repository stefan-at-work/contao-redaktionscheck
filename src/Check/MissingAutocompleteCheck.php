<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class MissingAutocompleteCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'missing_autocomplete';
    }

    public function getSeverity(): Severity
    {
        return Severity::Review;
    }

    public function getCriteria(): array
    {
        return ['1.3.5'];
    }

    public function isConfirmable(): bool
    {
        return true;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            foreach ($item->missingAutocomplete as $field) {
                yield new Violation($item, $field);
            }
        }
    }
}
