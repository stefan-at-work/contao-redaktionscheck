<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

/**
 * The template of a custom element may use the image as a background or set the
 * alternative text itself, so this is not necessarily an error.
 */
final class CustomElementAltTextCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'custom_element_alt_text';
    }

    public function getSeverity(): Severity
    {
        return Severity::Review;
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
                if ('' === $image->alt && !$image->decorative && !$image->certain) {
                    yield new Violation($item, $image->source, $image->altInFile ? $image->source : '', $image->fileOnly ? [$image->source] : []);
                }
            }
        }
    }
}
