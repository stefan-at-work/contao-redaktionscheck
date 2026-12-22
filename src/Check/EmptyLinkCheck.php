<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class EmptyLinkCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'empty_link';
    }

    public function getSeverity(): Severity
    {
        return Severity::Error;
    }

    public function getCriteria(): array
    {
        return ['2.4.4'];
    }

    public function isConfirmable(): bool
    {
        return false;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            foreach ($item->links as $link) {
                // Images without an alternative text are reported by the image link check
                if ('' === $link->name && !$link->hasImage) {
                    yield new Violation($item, $link->href);
                }
            }
        }
    }
}
