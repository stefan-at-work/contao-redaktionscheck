<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

/**
 * Only compares headings within the content, because headings from the layout or a
 * module are not known here.
 */
final class SkippedHeadingLevelCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'skipped_heading_level';
    }

    public function getSeverity(): Severity
    {
        return Severity::Review;
    }

    public function getCriteria(): array
    {
        return ['1.3.1', '2.4.6'];
    }

    public function isConfirmable(): bool
    {
        return true;
    }

    public function check(Subject $subject): iterable
    {
        $previous = [];

        foreach ($subject->items as $item) {
            foreach ($item->headings as $heading) {
                if ('' === $heading->text) {
                    continue;
                }

                $last = $previous[$item->sequence] ?? null;

                if ($last && $heading->level > $last->level + 1) {
                    yield new Violation($item, \sprintf('h%d → h%d: %s', $last->level, $heading->level, $heading->text));
                }

                $previous[$item->sequence] = $heading;
            }
        }
    }
}
