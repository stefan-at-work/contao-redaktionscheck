<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Pdf;

use StefanAtWork\RedaktionscheckBundle\Content\Text;
use StefanAtWork\RedaktionscheckBundle\Content\UploadDirectory;

/**
 * Reads what screen readers need from a PDF file.
 */
class PdfInspector
{
    private const MAX_TEXT_LENGTH = 4096;

    /** @var array<string, PdfInfo> By absolute path, because the same file can be linked in different ways */
    private array $cache = [];

    public function __construct(private readonly UploadDirectory $uploads)
    {
    }

    /**
     * @param string $path Relative to the project directory
     *
     * @return PdfInfo|null Null if there is no such file in the upload directory
     */
    public function inspect(string $path): PdfInfo|null
    {
        if (null === $file = $this->uploads->resolve($path)) {
            return null;
        }

        return ($this->cache[$file] ??= $this->read($path, $file))->withPath($path);
    }

    public function reset(): void
    {
        $this->cache = [];
    }

    private function read(string $path, string $file): PdfInfo
    {
        try {
            $document = new PdfDocument($file);
            $catalog = $document->dictionary($document->trailer['Root'] ?? null);

            if ('/Catalog' !== $document->resolve($catalog['Type'] ?? null)) {
                throw new PdfException('The catalog is missing.');
            }

            $structure = $document->dictionary($catalog['StructTreeRoot'] ?? null);

            return new PdfInfo(
                $path,
                true,
                [] !== $structure,
                $this->title($document, $catalog),
                $this->text($document, $catalog['Lang'] ?? null) ?: $this->structureLanguage($document, $structure),
            );
        } catch (PdfException|\Error) {
            // Not even an unexpected value may stop the scan of the other contents
            return new PdfInfo($path, false, title: null);
        }
    }

    /**
     * @param array<string, mixed> $catalog
     */
    private function title(PdfDocument $document, array $catalog): string|null
    {
        $info = $document->dictionary($document->trailer['Info'] ?? null);

        if ('' !== $title = $this->text($document, $info['Title'] ?? null)) {
            // The value of an encrypted file is not readable, but there is one
            return $document->isEncrypted() ? null : $title;
        }

        if (!($catalog['Metadata'] ?? null) instanceof PdfReference) {
            return '';
        }

        if ($document->isEncrypted()) {
            return null;
        }

        try {
            $metadata = $document->stream($catalog['Metadata']);
        } catch (PdfException) {
            return null;
        }

        return $this->metadataTitle($metadata);
    }

    /**
     * Reads the first <rdf:li> in <dc:title>. A regular expression could take very long
     * for manipulated data.
     */
    private function metadataTitle(string $metadata): string
    {
        $position = 0;

        foreach (['<dc:title', '<rdf:li', '>'] as $token) {
            if (false === $position = strpos($metadata, $token, $position)) {
                return '';
            }

            $position += \strlen($token);
        }

        $end = strpos($metadata, '</rdf:li>', $position);

        return false === $end ? '' : Text::plain(mb_scrub(substr($metadata, $position, min($end - $position, self::MAX_TEXT_LENGTH)), 'UTF-8'));
    }

    /**
     * Some programs only write the language to the topmost structure element.
     *
     * @param array<string, mixed> $structure
     */
    private function structureLanguage(PdfDocument $document, array $structure): string
    {
        $child = $document->resolve($structure['K'] ?? null);

        if (\is_array($child) && array_is_list($child)) {
            $child = $document->resolve($child[0] ?? null);
        }

        return $this->text($document, \is_array($child) ? $child['Lang'] ?? null : null);
    }

    private function text(PdfDocument $document, mixed $value): string
    {
        $value = $document->resolve($value);

        if (!\is_string($value) || !str_starts_with($value, '(')) {
            return '';
        }

        $value = substr($value, 1, self::MAX_TEXT_LENGTH);

        $value = match (true) {
            str_starts_with($value, "\xFE\xFF") => mb_convert_encoding(substr($value, 2), 'UTF-8', 'UTF-16BE'),
            str_starts_with($value, "\xFF\xFE") => mb_convert_encoding(substr($value, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($value, "\xEF\xBB\xBF") => mb_scrub(substr($value, 3), 'UTF-8'),
            default => mb_convert_encoding($value, 'UTF-8', 'Windows-1252'),
        };

        return Text::squish(str_replace("\0", '', $value));
    }
}
