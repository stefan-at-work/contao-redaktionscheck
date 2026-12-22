<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

/**
 * A file without structure has to be exported again anyway, so it is only reported once.
 */
final class MissingPdfLanguageCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'missing_pdf_language';
    }

    public function getSeverity(): Severity
    {
        return Severity::Error;
    }

    public function getCriteria(): array
    {
        return ['3.1.1'];
    }

    public function isConfirmable(): bool
    {
        return true;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            foreach ($item->pdfs as $pdf) {
                if ($pdf->tagged && '' === $pdf->language) {
                    yield new Violation($item, $pdf->path, sourceFiles: [$pdf->path]);
                }
            }
        }
    }
}
