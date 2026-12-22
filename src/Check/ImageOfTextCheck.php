<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class ImageOfTextCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'image_of_text';
    }

    public function getSeverity(): Severity
    {
        return Severity::Review;
    }

    public function getCriteria(): array
    {
        return ['1.1.1', '1.4.5'];
    }

    public function isConfirmable(): bool
    {
        return true;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            foreach ($item->imageTexts as $path => $text) {
                if ($this->isSentence($text)) {
                    yield new Violation($item, basename($path).': '.$text, sourceFiles: [$path]);
                }
            }
        }
    }

    /**
     * One or two words are usually a logo.
     */
    private function isSentence(string $text): bool
    {
        return preg_match_all('/[\p{L}\p{N}]{2,}/u', $text) >= 3
            && (preg_match_all('/\p{L}{3,}/u', $text) >= 2 || preg_match('/\p{L}{5,}/u', $text));
    }
}
