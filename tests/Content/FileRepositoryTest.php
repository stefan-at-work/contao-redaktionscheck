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

    public static function links(): iterable
    {
        yield ['files/a.pdf', 'files/a.pdf'];
        yield ['/files/Preis%20liste.pdf?v=1#page=2', 'files/Preis liste.pdf'];
        yield ['{{file::6939a448-9806-11e8-bec3-b88687c6e4c9}}', 'files/tag.pdf'];
        yield ['{{file::6939a448-9806-11e8-bec3-b88687c6e4c9|urlattr}}#page=2', 'files/tag.pdf'];
        yield ['%7B%7Bfile::6939a448-9806-11e8-bec3-b88687c6e4c9%7D%7D', 'files/tag.pdf'];
        yield ['https://example.org/a.pdf', null];
        yield ['//example.org/a.pdf', null];
        yield ['mailto:a@example.org', null];
        yield ['{{link_url::1}}', null];
        yield ['#top', null];
        yield ['', null];
    }
}
