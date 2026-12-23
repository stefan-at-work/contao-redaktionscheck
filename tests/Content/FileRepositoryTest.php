<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Tests\Content;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StefanAtWork\RedaktionscheckBundle\Content\FileRepository;
use StefanAtWork\RedaktionscheckBundle\Content\UploadDirectory;

final class FileRepositoryTest extends TestCase
{
    #[DataProvider('links')]
    public function testFindsLinkedFiles(string $href, string|null $expected): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn(['uuid' => 'x', 'path' => 'files/tag.pdf', 'type' => 'file', 'extension' => 'pdf', 'meta' => null]);

        $this->assertSame($expected, (new FileRepository($connection, new UploadDirectory('/', 'files')))->findLinkedPath($href));
    }

    public function testReadsOnlyTheBeginningOfLargeFiles(): void
    {
        $directory = sys_get_temp_dir().'/redaktionscheck-'.bin2hex(random_bytes(6));
        mkdir($directory.'/files', recursive: true);
        file_put_contents($directory.'/files/a.md', str_repeat('a', 3 * 1024 * 1024));

        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn(['uuid' => 'x', 'path' => 'files/a.md', 'type' => 'file', 'extension' => 'md', 'meta' => null]);

        try {
            $this->assertSame(2 * 1024 * 1024, \strlen((new FileRepository($connection, new UploadDirectory($directory, 'files')))->read(str_repeat('x', 16))));
        } finally {
            unlink($directory.'/files/a.md');
            rmdir($directory.'/files');
            rmdir($directory);
        }
    }

    public static function links(): iterable
    {
        yield ['files/a.pdf', 'files/a.pdf'];
        yield ['/files/Preis%20liste.pdf?v=1#page=2', 'files/Preis liste.pdf'];
        yield ['{{file::6939a448-9806-11e8-bec3-b88687c6e4c9}}', 'files/tag.pdf'];
        yield ['{{file::6939a448-9806-11e8-bec3-b88687c6e4c9|urlattr}}#page=2', 'files/tag.pdf'];
        yield ['%7B%7Bfile::6939a448-9806-11e8-bec3-b88687c6e4c9%7D%7D', 'files/tag.pdf'];
        yield ['{{file::'.str_repeat('-', 36).'}}', null];
        yield ['{{file::6939a4489-806-11e8-bec3-b88687c6e4c9}}', null];
        yield ['https://example.org/a.pdf', null];
        yield ['//example.org/a.pdf', null];
        yield ['mailto:a@example.org', null];
        yield ['{{link_url::1}}', null];
        yield ['#top', null];
        yield ['', null];
    }
}
