<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

use Contao\StringUtil;
use Doctrine\DBAL\Connection;

/**
 * @phpstan-type File array{uuid: string, path: string, type: string, extension: string, meta: array<string, array<string, string>>}
 */
class FileRepository
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'heic', 'jxl', 'svg', 'svgz'];
    private const VIDEO_EXTENSIONS = ['mp4', 'm4v', 'mov', 'webm', 'ogv', 'wmv', 'avi'];

    private const MAX_READ_LENGTH = 2 * 1024 * 1024;

    /** @var array<string, File|null> */
    private array $files = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly UploadDirectory $uploads,
    ) {
    }

    /**
     * @return File|null
     */
    public function find(string|null $uuid): array|null
    {
        $uuid = $this->toBinary($uuid);

        if (null === $uuid) {
            return null;
        }

        if (!\array_key_exists($uuid, $this->files)) {
            $row = $this->connection->fetchAssociative('SELECT uuid, path, type, extension, meta FROM tl_files WHERE uuid = ?', [$uuid]);
            $this->files[$uuid] = $row ? $this->hydrate($row) : null;
        }

        return $this->files[$uuid];
    }

    /**
     * Returns the images of a file selection. Folders are replaced with the
     * images they contain, like in the gallery element.
     *
     * @return list<File>
     */
    public function findImages(mixed $selection): array
    {
        return $this->findByExtension($selection, self::IMAGE_EXTENSIONS);
    }

    /**
     * Returns the paths of the PDF files of a selection.
     *
     * @return list<string>
     */
    public function findPdfs(mixed $selection): array
    {
        return array_column($this->findByExtension($selection, ['pdf']), 'path');
    }

    /**
     * Returns the path of a file an editor has linked, either with its address or with
     * the insert tag {{file::*}}.
     */
    public function findLinkedPath(string $href): string|null
    {
        $href = rawurldecode($href);

        if (preg_match('/^\{\{file::([0-9a-f-]{36})(?:[|:?][^}]*)?\}\}/i', $href, $match)) {
            return $this->find($match[1])['path'] ?? null;
        }

        // Addresses with a host may belong to another website
        return preg_match('~^/?((?!/)[^:{}?#]+)(?:[?#].*)?$~', $href, $match) ? $match[1] : null;
    }

    /**
     * @param list<string> $extensions
     *
     * @return list<File>
     */
    private function findByExtension(mixed $selection, array $extensions): array
    {
        $files = [];

        foreach (StringUtil::deserialize($selection, true) as $uuid) {
            $file = \is_string($uuid) ? $this->find($uuid) : null;

            if (!$file) {
                continue;
            }

            if ('folder' !== $file['type']) {
                $files[] = $file;

                continue;
            }

            foreach ($this->connection->fetchAllAssociative("SELECT uuid, path, type, extension, meta FROM tl_files WHERE pid = ? AND type = 'file' ORDER BY name", [$file['uuid']]) as $row) {
                $files[] = $this->hydrate($row);
            }
        }

        return array_values(array_filter($files, static fn (array $file): bool => \in_array($file['extension'], $extensions, true)));
    }

    public function containsVideo(mixed $selection): bool
    {
        foreach (StringUtil::deserialize($selection, true) as $uuid) {
            $file = \is_string($uuid) ? $this->find($uuid) : null;

            if ($file && \in_array($file['extension'], self::VIDEO_EXTENSIONS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the beginning of a text file.
     */
    public function read(string|null $uuid): string
    {
        $file = $this->find($uuid);
        $path = $file ? $this->uploads->resolve($file['path']) : null;

        return null !== $path ? (string) file_get_contents($path, length: self::MAX_READ_LENGTH) : '';
    }

    /**
     * Uses the first locale that has metadata, even if the alternative text is empty.
     * This is what Contao does as well.
     *
     * @param array<string, array<string, string>> $meta
     * @param list<string>                         $locales
     *
     * @return array<string, string>|null
     */
    public static function metadata(array $meta, array $locales): array|null
    {
        foreach ($locales as $locale) {
            if (isset($meta[$locale])) {
                return $meta[$locale];
            }
        }

        return null;
    }

    public function reset(): void
    {
        $this->files = [];
    }

    /**
     * @return File
     */
    private function hydrate(array $row): array
    {
        return [
            'uuid' => $row['uuid'],
            'path' => $row['path'],
            'type' => $row['type'],
            'extension' => strtolower((string) $row['extension']),
            'meta' => array_filter(StringUtil::deserialize($row['meta'], true), is_array(...)),
        ];
    }

    private function toBinary(string|null $uuid): string|null
    {
        return match (true) {
            16 === \strlen((string) $uuid) => $uuid,
            1 === preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/Di', (string) $uuid) => StringUtil::uuidToBin($uuid),
            default => null,
        };
    }
}
