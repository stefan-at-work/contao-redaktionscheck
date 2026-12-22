<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

/**
 * Can be confirmed because decorative images must have an empty alternative text.
 */
final class MissingAltTextCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'missing_alt_text';
    }

    public function getSeverity(): Severity
    {
        return Severity::Error;
    }

    public function getCriteria(): array
    {
        return ['1.1.1'];
    }

    public function isConfirmable(): bool
    {
        return true;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            foreach ($item->images as $image) {
                if ('' === $image->alt && !$image->linked && !$image->decorative && $image->certain) {
                    yield new Violation($item, $image->source, $image->altInFile ? $image->source : '', $image->fileOnly ? [$image->source] : []);
                }
            }
        }
    }
}
