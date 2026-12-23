<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class AmbiguousLinkTextCheck implements CheckInterface
{
    public function __construct(private readonly VagueLinkTextCheck $vagueLinkTextCheck)
    {
    }

    public function getId(): string
    {
        return 'ambiguous_link_text';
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
        $targets = [];

        foreach ($subject->items as $item) {
            foreach ($item->links as $link) {
                $name = mb_strtolower($link->name);

                // Vague link texts have their own check
                if ('' === $name || $this->vagueLinkTextCheck->isVague($name)) {
                    continue;
                }

                $target = rtrim(preg_replace('/\|[a-z]+(?=}})/', '', $link->href) ?? $link->href, '/');

                if (!isset($targets[$name])) {
                    $targets[$name] = [$target => true];
                } elseif (!isset($targets[$name][$target])) {
                    $targets[$name][$target] = true;

                    yield new Violation($item, $link->name.' → '.$link->href);
                }
            }
        }
    }
}
