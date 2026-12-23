<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Tests\Content;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StefanAtWork\RedaktionscheckBundle\Content\Color;
use StefanAtWork\RedaktionscheckBundle\Content\HtmlParser;
use StefanAtWork\RedaktionscheckBundle\Content\StyleInspector;

final class StyleInspectorTest extends TestCase
{
    #[DataProvider('colors')]
    public function testParsesColors(string $value, string|null $expected): void
    {
        $color = Color::parse($value);

        $this->assertSame($expected, $color ? (string) $color : null);
    }

    public static function colors(): iterable
    {
        yield ['#ABC', '#aabbcc'];
        yield ['#a1b2c3', '#a1b2c3'];
        yield ['#a1b2c3ff', '#a1b2c3'];
        yield ['#a1b2c380', null];
        yield [' Red ', '#ff0000'];
        yield ['rgb(255, 0, 10)', '#ff000a'];
        yield ['rgb(100% 0% 50% / 1)', '#ff0080'];
        yield ['rgba(0, 0, 0, 0.5)', null];
        yield ['hsl(120, 100%, 25%)', '#008000'];
        yield ['hsl(210deg 50% 40%)', '#336699'];
        yield ['var(--main)', null];
        yield ['transparent', null];
        yield ['rgb(var(--a), 1, 2)', null];
        yield ['', null];
    }

    public function testCalculatesTheContrast(): void
    {
        $this->assertSame(21.0, round(Color::parse('#000')->contrast(Color::parse('#fff')), 2));
        $this->assertSame(4.48, round(Color::parse('#fff')->contrast(Color::parse('#777')), 2));
        $this->assertSame(1.0, Color::parse('red')->contrast(Color::parse('red')));
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('contrasts')]
    public function testFindsLowContrast(string $html, array $expected, string $background = '#ffffff'): void
    {
        $this->assertSame($expected, (new HtmlParser(new StyleInspector($background)))->parse($html)->lowContrast);
    }

    public static function contrasts(): iterable
    {
        yield 'no colour' => ['<p>A</p>', []];
        yield 'enough' => ['<p style="color:#767676">A</p>', []];
        yield 'assumed background' => ['<p><span style="color: #777;">A</span> B</p>', ['A (#777777, 4.47:1)']];
        yield 'dark website' => ['<p style="color:#333">A</p>', ['A (#333333, 1.49:1)'], '#111'];
        yield 'white text needs another background' => ['<p style="color:#fff">A</p>', []];
        yield 'both colours' => ['<p style="background-color:#ff0;color:#fff">A</p>', ['A (#ffffff / #ffff00, 1.07:1)']];
        yield 'white on dark' => ['<div style="background:#000 none"><p style="color:white">A</p></div>', []];
        yield 'dark on dark' => ['<div style="background:#000"><p style="color:#222">A</p></div>', ['A (#222222 / #000000, 1.31:1)']];
        yield 'background around the text' => ['<p style="color:#767676">A <span style="background:#ddd">B</span></p>', ['B (#767676 / #dddddd, 3.34:1)']];
        yield 'image' => ['<div style="background:#fff url(a;b.jpg)"><p style="color:#ccc">A</p></div>', []];
        yield 'translucent' => ['<div style="background-color:rgba(0,0,0,.5)"><p style="color:#ccc">A</p></div>', []];
        yield 'transparent' => ['<p style="color:#ccc;background:transparent">A</p>', ['A (#cccccc, 1.60:1)']];
        yield 'variable' => ['<p style="color:#ccc"><span style="color:var(--a)">A</span></p>', []];
        yield 'large text' => ['<p style="color:#888;font-size:24px">A</p><h2 style="color:#888">B</h2>', []];
        yield 'large bold text' => ['<p style="color:#888;font-size:14pt"><strong>A</strong> B</p>', ['B (#888888, 3.54:1)']];
        yield 'too light for large text' => ['<h1 style="color:#aaa">A</h1>', ['A (#aaaaaa, 2.32:1)']];
        yield 'one finding per formatting' => ['<p style="color:#999">A <em>B</em> C</p>', ['A B C (#999999, 2.84:1)']];
        yield 'links have their own colour' => ['<p style="color:#999"><a href="#">A</a></p>', []];
        yield 'coloured link' => ['<a href="#" style="color:#999">A</a>', ['A (#999999, 2.84:1)']];
        yield 'old markup' => ['<table bgcolor="#eeeeee"><tr><td><font color="gray">A</font></td></tr></table>', ['A (#808080 / #eeeeee, 3.40:1)']];
        yield 'hidden' => ['<p style="color:#999;display:none">A</p>', []];
        yield 'no text' => ['<p style="color:#999">&nbsp;<script>a</script></p>', []];
        yield 'important' => ['<p style="COLOR: #999 !important">A</p>', ['A (#999999, 2.84:1)']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('sizes')]
    public function testFindsSmallText(string $html, array $expected): void
    {
        $this->assertSame($expected, (new HtmlParser())->parse($html)->smallText);
    }

    public static function sizes(): iterable
    {
        yield 'default' => ['<p>A <small>B</small></p>', []];
        yield 'px' => ['<p style="font-size:11px">A</p><p style="font-size:12px">B</p>', ['A (11px)']];
        yield 'pt' => ['<p style="font-size:8pt">A</p><p style="font-size:9pt">B</p>', ['A (8pt)']];
        yield 'relative' => ['<p style="font-size:70%">A</p><p style="font-size:.8em">B</p>', ['A (70%)']];
        yield 'nested' => ['<div style="font-size:.8em">A <span style="font-size:.8em">B</span></div>', ['B (.8em)']];
        yield 'enlarged again' => ['<div style="font-size:10px"><p style="font-size:1rem">A</p></div>', []];
        yield 'keyword' => ['<p style="font-size:x-small">A</p><p style="font-size:small">B</p>', ['A (x-small)']];
        yield 'shorthand' => ['<p style="font: italic 10px/1.5 Arial">A</p>', ['A (10px)']];
        yield 'old markup' => ['<font size="1">A</font><font size="2">B</font>', ['A (size=1)']];
        yield 'unknown' => ['<p style="font-size:calc(1px + 1vw)">A</p><p style="font-size:0">B</p>', []];
        yield 'address in the style' => ['<p style="background:url(data:image/png;base64,AA==);font-size:10px">A</p>', ['A (10px)']];
        yield 'same formatting' => ['<div style="font-size:10px"><p>A</p><p>B</p></div><p style="font-size:10px">C</p>', ['A B (10px)', 'C (10px)']];
        yield 'superscript' => ['<p>A<sup style="font-size:9px">1</sup></p>', []];
    }

    public function testUsesTheConfiguredSize(): void
    {
        $this->assertSame([], (new HtmlParser(new StyleInspector(minFontSize: 10)))->parse('<p style="font-size:11px">A</p>')->smallText);
    }

    public function testRejectsInvalidBackgrounds(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new StyleInspector('transparent');
    }
}
