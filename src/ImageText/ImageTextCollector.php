<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\ImageText;

use StefanAtWork\RedaktionscheckBundle\Content\FileRepository;
use StefanAtWork\RedaktionscheckBundle\Content\Subject;
use StefanAtWork\RedaktionscheckBundle\Content\UploadDirectory;

/**
 * Adds the texts that have been recognised in the images and registers new images.
 */
class ImageTextCollector
{
    /** Vector graphics are usually icons and logos, and browsers cannot show HEIC */
    private const MIME_TYPES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
    ];

    /** @var array<string, string|null>|null */
    private array|null $texts = null;

    /** @var array<string, string> Paths by hash */
    private array $paths = [];

    /** @var array<string, string|null> Hashes by path */
    private array $hashes = [];

    public function __construct(
        private readonly ImageTextRepository $repository,
        private readonly FileRepository $files,
        private readonly UploadDirectory $uploads,
    ) {
    }

    /**
     * @return string|null Null if the file is not an image that can be searched
     */
    public static function mimeType(string $path): string|null
    {
        return self::MIME_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
    }

    public function addTexts(Subject $subject): void
    {
        $this->texts ??= $this->repository->findAll();

        foreach ($subject->items as $item) {
            foreach ($item->images as $image) {
                $path = $this->files->findLinkedPath($image->source);
                $hash = null !== $path ? $this->hashes[$path] ??= $this->hash($path) : null;

                if (null === $hash || null === $path) {
                    continue;
                }

                $this->paths[$hash] = $path;

                if ('' !== ($text = $this->texts[$hash] ?? '')) {
                    $item->imageTexts[$path] = $text;
                }
            }
        }
    }

    /**
     * Has to be called after all subjects, because images that are not in use any more are removed.
     */
    public function finish(): void
    {
        $this->repository->replaceAll($this->paths);

        $this->texts = null;
        $this->paths = [];
        $this->hashes = [];
    }

    private function hash(string $path): string|null
    {
        if (null === self::mimeType($path)) {
            return null;
        }

        $file = $this->uploads->resolve($path);
        $hash = null !== $file ? sha1_file($file) : false;

        return $hash ? sha1($path.'|'.$hash) : null;
    }
}
