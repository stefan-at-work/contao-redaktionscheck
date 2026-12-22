<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Tests\Content;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StefanAtWork\RedaktionscheckBundle\Content\UploadDirectory;

final class UploadDirectoryTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = realpath(sys_get_temp_dir()).'/redaktionscheck-'.bin2hex(random_bytes(6));

        foreach (['project/var', 'project/files-secret', 'shared/folder.pdf'] as $folder) {
            mkdir($this->directory.'/'.$folder, recursive: true);
        }

        foreach (['project/var/a.pdf', 'project/files-secret/a.pdf', 'shared/a.pdf', 'outside.pdf'] as $file) {
            touch($this->directory.'/'.$file);
        }

        symlink($this->directory.'/shared', $this->directory.'/project/files');
        symlink($this->directory.'/shared/a.pdf', $this->directory.'/shared/inside.pdf');
        symlink($this->directory.'/outside.pdf', $this->directory.'/shared/outside.pdf');
        symlink($this->directory.'/project/var', $this->directory.'/shared/var');
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), [
            ...array_map(fn (string $link): string => $this->directory.'/'.$link, ['shared/var', 'shared/outside.pdf', 'shared/inside.pdf', 'project/files']),
            ...array_map(fn (string $file): string => $this->directory.'/'.$file, ['project/var/a.pdf', 'project/files-secret/a.pdf', 'shared/a.pdf', 'outside.pdf']),
        ]);

        foreach (['project/var', 'project/files-secret', 'project', 'shared/folder.pdf', 'shared', ''] as $folder) {
            rmdir($this->directory.'/'.$folder);
        }
    }

    #[DataProvider('paths')]
    public function testResolve(string $path, string|null $expected): void
    {
        $this->assertSame(
            null === $expected ? null : $this->directory.'/'.$expected,
            (new UploadDirectory($this->directory.'/project', 'files'))->resolve($path),
        );
    }

    public static function paths(): iterable
    {
        yield 'the upload directory is a link' => ['files/a.pdf', 'shared/a.pdf'];
        yield 'link to a file in the upload directory' => ['files/inside.pdf', 'shared/a.pdf'];
        yield 'link to a file outside' => ['files/outside.pdf', null];
        yield 'link to a folder outside' => ['files/var/a.pdf', null];
        yield 'another folder' => ['var/a.pdf', null];
        yield 'folder with a similar name' => ['files-secret/a.pdf', null];
        yield 'parent folder' => ['files/../var/a.pdf', null];
        yield 'parent folder that leads back' => ['files/../files/a.pdf', null];
        yield 'absolute path' => ['/files/a.pdf', null];
        yield 'missing' => ['files/b.pdf', null];
        yield 'folder' => ['files/folder.pdf', null];
        yield 'null byte' => ["files/a.pdf\0", null];
        yield 'empty' => ['', null];
    }
}
