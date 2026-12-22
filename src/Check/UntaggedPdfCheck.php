<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class UntaggedPdfCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'untagged_pdf';
    }

    public function getSeverity(): Severity
    {
        return Severity::Error;
    }

    public function getCriteria(): array
    {
        return ['1.1.1', '1.3.1'];
    }

    public function isConfirmable(): bool
    {
        return true;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            foreach ($item->pdfs as $pdf) {
                if ($pdf->readable && !$pdf->tagged) {
                    yield new Violation($item, $pdf->path, sourceFiles: [$pdf->path]);
                }
            }
        }
    }
}
