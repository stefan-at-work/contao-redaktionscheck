<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Tests\Cts;

use PHPUnit\Framework\TestCase;
use StefanAtWork\RedaktionscheckBundle\Content\FileRepository;
use StefanAtWork\RedaktionscheckBundle\Content\HtmlParser;
use StefanAtWork\RedaktionscheckBundle\Content\Item;
use StefanAtWork\RedaktionscheckBundle\Cts\CtsDefinitions;
use StefanAtWork\RedaktionscheckBundle\Cts\CtsElementReader;
use StefanAtWork\RedaktionscheckBundle\Element\ElementContent;
use StefanAtWork\RedaktionscheckBundle\Pdf\PdfInfo;
use StefanAtWork\RedaktionscheckBundle\Pdf\PdfInspector;

final class CtsElementReaderTest extends TestCase
{
    public function testReadsEncodedTexts(): void
    {
        $item = $this->read(
            [['ctsheadline', 'inputUnit'], ['ctsheight', 'inputUnit'], ['ctstextarea', 'textarea', 'html' => true], ['ctsproperties', 'listWizard']],
            [
                'ctsheadline' => ['value' => 'A &#38; B', 'unit' => 'h3'],
                'ctsheight' => ['value' => '100', 'unit' => 'px'],
                'ctstextarea' => '&#60;h4&#62;Neu&#60;/h4&#62;&#60;p&#62;&#60;a href="/x"&#62;hier&#60;/a&#62;&#60;/p&#62;',
                'ctsproperties' => ['&#60;a href="/y"&#62;mehr&#60;/a&#62;'],
            ],
        );

        $this->assertSame([[3, 'A & B'], [4, 'Neu']], array_map(static fn ($heading): array => [$heading->level, $heading->text], $item->headings));
        $this->assertSame(['hier', 'mehr'], array_column($item->links, 'name'));
        $this->assertSame('A & B', $item->label);
    }

    public function testPairsImagesWithTheirAlternativeText(): void
    {
        $item = $this->read(
            [
                ['ctsimage', 'fileTree'], ['ctsalternativertext', 'text'], ['ctsimageurl', 'text', 'url' => true],
                ['ctsimagehover', 'fileTree', 'group' => 2], ['ctsalternativertexthover', 'text', 'group' => 2],
                ['ctsimage3', 'fileTree', 'group' => 3],
            ],
            ['ctsimage' => ['a'], 'ctsalternativertext' => 'Haus', 'ctsimageurl' => '/x', 'ctsimagehover' => ['b'], 'ctsimage3' => ['c']],
        );

        $this->assertSame(['Haus', '', ''], array_column($item->images, 'alt'));
        $this->assertSame([false, false, false], array_column($item->images, 'certain'));
        $this->assertSame([], $item->links);
    }

    public function testIgnoresBackgroundsAndDownloads(): void
    {
        $item = $this->read(
            [['ctsaddbgimage', 'fileTree'], ['ctsoverlayimg', 'fileTree'], ['osm_marker_1', 'fileTree'], ['ctsfileselect', 'fileTree', 'extensions' => 'jpg,pdf']],
            ['ctsaddbgimage' => ['a'], 'ctsoverlayimg' => ['a'], 'osm_marker_1' => ['a'], 'ctsfileselect' => ['a']],
        );

        $this->assertSame([], $item->images);
        $this->assertSame(['a.pdf'], array_keys($item->pdfs));
    }

    public function testIgnoresAnImageUsedAsBackground(): void
    {
        $fields = [['ctsimgasbg', 'select'], ['ctsimage', 'fileTree'], ['ctsalternativertext', 'text']];

        $this->assertSame([], $this->read($fields, ['ctsimgasbg' => 'bgimg', 'ctsimage' => ['a']])->images);
        $this->assertCount(1, $this->read($fields, ['ctsimgasbg' => 'figureimg', 'ctsimage' => ['a']])->images);
    }

    public function testPairsLinksWithTheirText(): void
    {
        $item = $this->read(
            [
                ['ctshyperlink', 'text', 'url' => true], ['ctstlinktext', 'text'], ['ctstlinktitle', 'text'],
                ['ctshyperlink2', 'text', 'url' => true], ['ctstlinktext2', 'text'],
                ['ctshyperlink3', 'text', 'url' => true, 'group' => 2], ['ctstlinktitle3', 'text', 'group' => 2],
            ],
            [
                'ctshyperlink' => '{{link_url::1}}', 'ctstlinktext' => 'Kontakt', 'ctstlinktitle' => 'Titel',
                'ctshyperlink2' => '/zwei', 'ctstlinktext2' => 'mehr',
                'ctshyperlink3' => '/drei', 'ctstlinktitle3' => 'Titel',
            ],
        );

        $this->assertSame([['Kontakt', '{{link_url::1}}'], ['mehr', '/zwei']], array_map(static fn ($link): array => [$link->name, $link->href], $item->links));
    }

    public function testToleratesMissingValues(): void
    {
        $this->assertEquals(new Item('tl_content', 1), $this->read([['ctsheadline', 'inputUnit'], ['ctstextarea', 'textarea', 'html' => true]], null));
        $this->assertEquals(new Item('tl_content', 1, label: 'x'), $this->read([['ctsheadline', 'inputUnit'], ['ctsimage', 'fileTree']], ['ctsheadline' => 'x', 'other' => 'y']));
    }

    public function testKnowsElementsWithoutAFieldForTheAlternativeText(): void
    {
        $field = static fn (string $name, string $type): array => ['name' => $name, 'type' => $type, 'url' => false];

        $definitions = $this->createStub(CtsDefinitions::class);
        $definitions->method('get')->willReturnCallback(static fn (string $type): array|null => match ($type) {
            'ctsgallery' => ['fields' => [$field('ctsgallery', 'fileTree'), $field('ctsheadline', 'text')], 'labels' => []],
            'ctsimagebox' => ['fields' => [$field('ctsimage', 'fileTree'), $field('ctsalternativertext', 'text')], 'labels' => []],
            default => null,
        });

        $reader = new CtsElementReader($definitions);

        $this->assertTrue($reader->needsFileMetadata('ctsgallery'));
        $this->assertFalse($reader->needsFileMetadata('ctsimagebox'));
        $this->assertFalse($reader->needsFileMetadata('image'));
    }

    private function read(array $fields, array|null $values): Item
    {
        $definition = ['fields' => [], 'labels' => []];

        foreach ($fields as $field) {
            $definition['fields'][$field[0]] = ['group' => 1, 'html' => false, 'url' => false, 'extensions' => 'jpg,png', ...$field, 'name' => $field[0], 'type' => $field[1]];
        }

        $definitions = $this->createStub(CtsDefinitions::class);
        $definitions->method('get')->willReturn($definition);

        $files = $this->createStub(FileRepository::class);
        $files->method('findImages')->willReturnCallback(static fn (array $selection): array => array_map(static fn (string $uuid): array => ['path' => $uuid.'.jpg', 'meta' => []], $selection));
        $files->method('findPdfs')->willReturnCallback(static fn (array $selection): array => array_map(static fn (string $uuid): string => $uuid.'.pdf', $selection));

        $pdfs = $this->createStub(PdfInspector::class);
        $pdfs->method('inspect')->willReturnCallback(static fn (string $path): PdfInfo => new PdfInfo($path));

        $item = new Item('tl_content', 1);
        (new CtsElementReader($definitions))->read(['type' => 'ctstest', 'ctselements' => $values ? serialize($values) : null], new ElementContent($item, new HtmlParser(), $files, $pdfs, ['de']));

        return $item;
    }
}
