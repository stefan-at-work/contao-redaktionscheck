<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class UnnamedImageLinkCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'unnamed_image_link';
    }

    public function getSeverity(): Severity
    {
        return Severity::Error;
    }

    public function getCriteria(): array
    {
        return ['2.4.4', '1.1.1'];
    }

    public function isConfirmable(): bool
    {
        return false;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            foreach ($item->images as $image) {
                if ('' === $image->alt && $image->linked) {
                    yield new Violation($item, $image->source, $image->altInFile ? $image->source : '', $image->fileOnly ? [$image->source] : []);
                }
            }
        }
    }
}
