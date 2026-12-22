<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Tests\Design;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StefanAtWork\RedaktionscheckBundle\Design\Measurement;

final class MeasurementTest extends TestCase
{
    private const PAGE = ['title' => 'Start', 'url' => '/start'];

    public function testReadsFindings(): void
    {
        $measurement = $this->create([
            ['type' => 'size', 'size' => 10.04, 'text' => " A\nB ", 'selector' => 'footer p', 'devices' => ['mobile', 'x', 1], 'articles' => [0, 3], 'pages' => [self::PAGE]],
            ['type' => 'contrast', 'color' => '#999999', 'background' => '#fff', 'required' => 4.5, 'ratio' => 9, 'selector' => 'p.a', 'devices' => ['mobile', 'desktop'], 'articles' => [3], 'pages' => [self::PAGE, ['url' => '/b?c=d']]],
        ]);

        $this->assertSame(
            [
                ['type' => 'contrast', 'text' => '', 'selector' => 'p.a', 'devices' => ['desktop', 'mobile'], 'articles' => [3], 'pages' => [self::PAGE, ['title' => '', 'url' => '/b?c=d']], 'color' => '#999999', 'background' => '#ffffff', 'ratio' => 2.84, 'required' => 4.5],
                ['type' => 'size', 'text' => 'A B', 'selector' => 'footer p', 'devices' => ['mobile'], 'articles' => [], 'pages' => [self::PAGE], 'size' => 10.0],
            ],
            $measurement->findings,
        );

        $this->assertSame([1, 1, 3, 7, 2, ['Shop']], [$measurement->count('size'), $measurement->count('contrast'), $measurement->pages, $measurement->total, $measurement->unclear, $measurement->failed]);
        $this->assertEquals($measurement, Measurement::fromJson($measurement->toJson()));
    }

    #[DataProvider('invalidFindings')]
    public function testIgnoresInvalidFindings(mixed $finding): void
    {
        $this->assertSame([], $this->create([$finding])->findings);
    }

    public static function invalidFindings(): iterable
    {
        yield ['text'];
        yield [['type' => 'other', 'color' => '#000', 'background' => '#000', 'pages' => [self::PAGE]]];
        yield [['type' => 'contrast', 'color' => 'red;x:url(a)', 'background' => '#000', 'pages' => [self::PAGE]]];
        yield [['type' => 'size', 'size' => 10]];

        foreach (['javascript:alert(1)', '//example.org', 'https://example.org', '/\\example.org', "/a\nb", ''] as $url) {
            yield $url => [['type' => 'size', 'size' => 10, 'pages' => [['title' => 'A', 'url' => $url]]]];
        }
    }

    #[DataProvider('invalidData')]
    public function testRejectsInvalidData(string $json): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Measurement::fromJson($json);
    }

    public static function invalidData(): iterable
    {
        yield [''];
        yield ['1'];
        yield ['{}'];
        yield ['{"findings":1}'];
    }

    private function create(array $findings): Measurement
    {
        return Measurement::fromJson(json_encode(['pages' => 3, 'total' => 7, 'unclear' => 2, 'failed' => ['Shop'], 'findings' => $findings], JSON_THROW_ON_ERROR));
    }
}
