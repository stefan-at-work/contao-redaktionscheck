<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

/**
 * A file without structure has to be exported again anyway, so it is only reported once.
 */
final class MissingPdfTitleCheck implements CheckInterface
{
    public function getId(): string
    {
        return 'missing_pdf_title';
    }

    public function getSeverity(): Severity
    {
        return Severity::Error;
    }

    public function getCriteria(): array
    {
        return ['2.4.2'];
    }

    public function isConfirmable(): bool
    {
        return true;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            foreach ($item->pdfs as $pdf) {
                if ($pdf->tagged && null !== $pdf->title && !$this->isUseful($pdf->title)) {
                    yield new Violation($item, $pdf->path.('' === $pdf->title ? '' : ' („'.$pdf->title.'“)'), sourceFiles: [$pdf->path]);
                }
            }
        }
    }

    /**
     * Office programs like to use the name of the source file.
     */
    private function isUseful(string $title): bool
    {
        return '' !== $title && !preg_match('/^(?:Microsoft (?:Word|PowerPoint|Excel) - |untitled$|unbenannt)|\.(?:docx?|xlsx?|pptx?|od[tsp]|indd|rtf|pdf)$/i', $title);
    }
}
