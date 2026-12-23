<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Pdf;

final readonly class PdfInfo
{
    /**
     * @param bool        $readable False if the file is damaged or encrypted
     * @param bool        $tagged   The document has a structure with headings, lists and so on
     * @param string|null $title    Null if it is unknown
     */
    public function __construct(
        public string $path,
        public bool $readable = true,
        public bool $tagged = false,
        public string|null $title = '',
        public string $language = '',
    ) {
    }

    public function withPath(string $path): self
    {
        return $path === $this->path ? $this : new self($path, $this->readable, $this->tagged, $this->title, $this->language);
    }
}
