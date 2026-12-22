<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

final readonly class Heading
{
    public function __construct(
        public int $level,
        public string $text,
    ) {
    }
}
