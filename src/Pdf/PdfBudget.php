<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Pdf;

/**
 * Limits the work for one file, because a damaged or manipulated file could keep the
 * scan busy forever. One unit is about one byte that has to be read.
 */
final class PdfBudget
{
    public function __construct(private int $units = 96 * 1024 * 1024)
    {
    }

    public function spend(int $units): void
    {
        $this->units -= $units;

        if ($this->units < 0) {
            throw new PdfException('The file is too complex.');
        }
    }
}
