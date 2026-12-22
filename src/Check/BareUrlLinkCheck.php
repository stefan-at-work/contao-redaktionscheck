<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class BareUrlLinkCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'bare_url_link';
    }

    public function getSeverity(): Severity
    {
        return Severity::Review;
    }

    public function getCriteria(): array
    {
        return ['2.4.4'];
    }

    public function isConfirmable(): bool
    {
        return true;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            foreach ($item->links as $link) {
                if (preg_match('~^(?:https?://|www\.)\S+$~i', $link->name)) {
                    yield new Violation($item, $link->name);
                }
            }
        }
    }
}
