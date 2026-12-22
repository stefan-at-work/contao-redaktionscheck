<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Pdf;

final readonly class PdfReference
{
    public function __construct(public int $number)
    {
    }
}
