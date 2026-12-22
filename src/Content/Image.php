<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

final readonly class Image
{
    /**
     * @param bool $linked     The image is the only content of a link
     * @param bool $decorative The editor has explicitly left the alternative text empty,
     *                         or a link text next to the image already describes it
     * @param bool $certain    The alternative text is shown exactly like this. This is not
     *                         known if the template of a custom element decides.
     * @param bool $altInFile  The alternative text comes from the metadata of the file, or it
     *                         could be added there. The source is the path of the file.
     * @param bool $fileOnly   The element has no field for the alternative text of this image
     */
    public function __construct(
        public string $source,
        public string $alt,
        public bool $linked = false,
        public bool $decorative = false,
        public bool $certain = true,
        public bool $altInFile = false,
        public bool $fileOnly = false,
    ) {
    }

    /**
     * Creates an image from a file of the file manager.
     *
     * @param string $alt     The value of the element as entered by the editor
     * @param string $fileAlt The value from the metadata of the file, used if the element has none
     */
    public static function fromFile(string $path, string $alt, string $fileAlt, bool $linked = false, bool $certain = true, bool $fileOnly = false): self
    {
        $altInFile = '' === $alt;
        $alt = $alt ?: $fileAlt;

        // Contao uses the insert tag {{empty}} for alternative texts that are empty on purpose
        $empty = str_starts_with($alt, '{{empty');

        return new self($path, $empty ? '' : Text::plain($alt), $linked, $empty && !$linked, $certain, $altInFile, $fileOnly && $altInFile);
    }
}
