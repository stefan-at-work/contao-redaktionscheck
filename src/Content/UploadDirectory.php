<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

/**
 * Finds the files of the file manager. The paths come from links that editors have
 * written, so they may point to any place on the server.
 */
class UploadDirectory
{
    public function __construct(
        private readonly string $projectDir,
        private readonly string $uploadPath,
    ) {
    }

    /**
     * @param string $path Relative to the project directory
     *
     * @return string|null The absolute path without symbolic links, null if there is no such file in the upload directory
     */
    public function resolve(string $path): string|null
    {
        // The permissions of Contao depend on the path as it is written
        if (str_contains($path, "\0") || preg_match('~(?:^|[/\\\\])\.\.(?:[/\\\\]|$)~', $path) || !str_starts_with($path, $this->uploadPath.'/')) {
            return null;
        }

        // The upload directory itself can be a symbolic link, for example with Deployer
        $root = realpath($this->projectDir.'/'.$this->uploadPath);
        $file = realpath($this->projectDir.'/'.$path);

        return $root && $file && str_starts_with($file, $root.\DIRECTORY_SEPARATOR) && is_file($file) ? $file : null;
    }
}
