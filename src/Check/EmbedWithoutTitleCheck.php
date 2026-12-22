<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class EmbedWithoutTitleCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'embed_without_title';
    }

    public function getSeverity(): Severity
    {
        return Severity::Review;
    }

    public function getCriteria(): array
    {
        return ['4.1.2'];
    }

    public function isConfirmable(): bool
    {
        return true;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            if ($item->embedWithoutTitle) {
                yield new Violation($item, $item->label);
            }
        }
    }
}
