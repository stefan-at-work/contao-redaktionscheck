<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class PoorAltTextCheck implements CheckInterface
{
    public function __construct(private readonly int $maxLength = 150)
    {
    }

    public function getId(): string
    {
        return 'poor_alt_text';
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
                if ('' !== $image->alt && $this->isPoor($image->alt)) {
                    yield new Violation($item, $image->alt, $image->altInFile ? $image->source : '', $image->altInFile ? [$image->source] : []);
                }
            }
        }
    }

    private function isPoor(string $alt): bool
    {
        return mb_strlen($alt) > $this->maxLength
            // File names like "team.jpg", "IMG_1234" or "team_foto_final"
            || preg_match('/\.(?:jpe?g|png|gif|webp|avif|svg|heic|jxl)$/i', $alt)
            || preg_match('/^(?:img|dsc|dscn|image|bild|foto|screenshot)?[_\-\s]*\d+$/i', $alt)
            || preg_match('/^[^\s]+_[^\s]+$/', $alt)
            // Screen readers already announce that this is an image
            || preg_match('/^(?:(?:ein|das|an?|the)\s+)?(?:bild|foto|grafik|abbildung|image|picture|photo|graphic)\s+(?:von|vom|mit|of|with)\b/iu', $alt);
    }
}
