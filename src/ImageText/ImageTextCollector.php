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
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];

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
        if (!\in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
            return null;
        }

        $file = $this->uploads->resolve($path);
        $hash = null !== $file ? sha1_file($file) : false;

        return $hash ? sha1($path.'|'.$hash) : null;
    }
}
