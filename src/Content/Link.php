<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

final readonly class Link
{
    /**
     * @param string $name The accessible name, i.e. what a screen reader announces
     */
    public function __construct(
        public string $name,
        public string $href,
        public bool $hasImage = false,
    ) {
    }
}
