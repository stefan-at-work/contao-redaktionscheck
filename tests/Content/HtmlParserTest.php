<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Tests\Content;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StefanAtWork\RedaktionscheckBundle\Content\HtmlParser;
use StefanAtWork\RedaktionscheckBundle\Content\ParsedHtml;

final class HtmlParserTest extends TestCase
{
    public function testReturnsNothingForEmptyValues(): void
    {
        $this->assertEquals(new ParsedHtml(), $this->parse(''));
        $this->assertEquals(new ParsedHtml(), (new HtmlParser())->parse(null));
    }

    public function testCollectsHeadingsInOrder(): void
    {
        $headings = $this->parse('<h2>Über uns</h2><h4>[nbsp]</h4><h3><img src="a.jpg" alt="Logo"></h3>')->headings;

        $this->assertSame([[2, 'Über uns'], [4, ''], [3, 'Logo']], array_map(static fn ($heading) => [$heading->level, $heading->text], $headings));
    }

    #[DataProvider('links')]
    public function testDeterminesTheAccessibleNameOfLinks(string $html, string|null $expected): void
    {
        $this->assertSame($expected, ($this->parse($html)->links[0] ?? null)?->name);
    }

    public static function links(): iterable
    {
        yield 'text' => ['<a href="/a">Preis<b>liste</b></a>', 'Preisliste'];
        yield 'empty' => ['<a href="/a"> &nbsp; </a>', ''];
        yield 'icon only' => ['<a href="/a"><i class="fa"></i></a>', ''];
        yield 'hidden text' => ['<a href="/a"><span aria-hidden="true">→</span></a>', ''];
        yield 'image' => ['<a href="/a"><img src="a.jpg" alt="Logo"></a>', 'Logo'];
        yield 'aria-label' => ['<a href="/a" aria-label="Startseite"><i></i></a>', 'Startseite'];
        yield 'title' => ['<a href="/a" title="Startseite"><i></i></a>', 'Startseite'];
        yield 'insert tag' => ['<a href="{{link_url::1}}">{{link_title::1}}</a>', '{{link_title::1}}'];
        yield 'anchor without target' => ['<a id="top"></a>', null];
    }

    #[DataProvider('images')]
    public function testClassifiesImages(string $html, string $alt, bool $linked, bool $decorative): void
    {
        $image = $this->parse($html)->images[0];

        $this->assertSame([$alt, $linked, $decorative], [$image->alt, $image->linked, $image->decorative]);
    }

    public static function images(): iterable
    {
        yield 'with text' => ['<img src="a.jpg" alt="Haus">', 'Haus', false, false];
        yield 'without attribute' => ['<img src="a.jpg">', '', false, false];
        yield 'empty attribute' => ['<img src="a.jpg" alt="">', '', false, false];
        yield 'empty on purpose' => ['<img src="a.jpg" alt="{{empty}}">', '', false, true];
        yield 'presentation' => ['<img src="a.jpg" alt="" role="presentation">', '', false, true];
        yield 'only content of a link' => ['<a href="/"><img src="a.jpg" alt=""></a>', '', true, false];
        yield 'next to the link text' => ['<a href="/"><img src="a.jpg" alt=""> Start</a>', '', false, true];
    }

    #[DataProvider('tables')]
    public function testFindsTablesWithoutHeader(string $html, array $expected): void
    {
        $this->assertSame($expected, $this->parse($html)->tablesWithoutHeader);
    }

    public static function tables(): iterable
    {
        yield 'no header' => ['<table><tr><td>A</td><td>B</td></tr><tr><td>1</td><td>2</td></tr></table>', ['A | B']];
        yield 'header' => ['<table><tr><th>A</th><th>B</th></tr><tr><td>1</td><td>2</td></tr></table>', []];
        yield 'layout' => ['<table role="presentation"><tr><td>A</td><td>B</td></tr><tr><td>1</td><td>2</td></tr></table>', []];
        yield 'single row' => ['<table><tr><td>A</td><td>B</td></tr></table>', []];
    }

    #[DataProvider('fakeHeadings')]
    public function testFindsFakeHeadings(string $html, array $expected): void
    {
        $this->assertSame($expected, $this->parse($html)->fakeHeadings);
    }

    public static function fakeHeadings(): iterable
    {
        yield 'bold paragraph' => ['<p><strong>Leistungen</strong></p><p>Text</p>', ['Leistungen']];
        yield 'partly bold' => ['<p><strong>Wichtig</strong> ist das</p><p>Text</p>', []];
        yield 'sentence' => ['<p><strong>Wir haben geschlossen.</strong></p><p>Text</p>', []];
        yield 'nothing follows' => ['<p>Text</p><p><strong>Ihr Team</strong></p>', []];
    }

    #[DataProvider('fakeLists')]
    public function testFindsFakeLists(string $html, array $expected): void
    {
        $this->assertSame($expected, $this->parse($html)->fakeLists);
    }

    public static function fakeLists(): iterable
    {
        yield 'line breaks' => ['<p>Wir bieten:<br>- Eins<br>- Zwei</p>', ['- Eins']];
        yield 'paragraphs' => ['<p>1. Eins</p><p>2. Zwei</p>', ['1. Eins']];
        yield 'one line' => ['<p>- Eins</p><p>Text</p>', []];
        yield 'dates' => ['<p>1. Januar<br>24. Dezember</p>', []];
        yield 'interrupted' => ['<p>- Eins</p><h2>Titel</h2><p>- Zwei</p>', []];
        yield 'real list' => ['<ul><li>Eins</li><li>Zwei</li></ul>', []];
    }

    #[DataProvider('longContents')]
    public function testReadsLongContentsQuickly(string $html): void
    {
        $start = hrtime(true);
        $this->parse($html);

        // This used to take several seconds
        $this->assertLessThan(1.5, (hrtime(true) - $start) / 1e9);
    }

    public static function longContents(): iterable
    {
        yield 'images in a link' => ['<a href="a">'.str_repeat('<img src="a">', 5000).'</a>'];
        yield 'semicolons' => ['<p style="'.str_repeat(';a', 50000).'">A</p>'];
        yield 'open parentheses' => ['<p style="'.str_repeat('a(;', 50000).'">A</p>'];
        yield 'paragraphs' => [str_repeat('<p><b>A</b></p>', 20000)];
    }

    public function testNamesEachLinkOfAnImage(): void
    {
        $images = $this->parse('<a href="a">A<img src="1"><img src="2"></a><a href="b"><img src="3"></a><img src="4"><a href="b"><img src="5"></a>')->images;

        $this->assertSame([false, false, true, false, true], array_column($images, 'linked'));
    }

    private function parse(string $html): ParsedHtml
    {
        return (new HtmlParser())->parse($html);
    }
}
