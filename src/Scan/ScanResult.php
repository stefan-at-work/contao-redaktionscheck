<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Scan;

final readonly class ScanResult
{
    public function __construct(
        public int $subjects,
        public int $items,
        public int $findings,
        public int $skipped = 0,
    ) {
    }
}
