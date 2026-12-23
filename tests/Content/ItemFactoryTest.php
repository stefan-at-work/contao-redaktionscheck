<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Tests\Content;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StefanAtWork\RedaktionscheckBundle\Content\FileRepository;
use StefanAtWork\RedaktionscheckBundle\Content\HtmlParser;
use StefanAtWork\RedaktionscheckBundle\Content\Image;
use StefanAtWork\RedaktionscheckBundle\Content\Item;
use StefanAtWork\RedaktionscheckBundle\Content\ItemFactory;
use StefanAtWork\RedaktionscheckBundle\Content\PaletteInspector;
use StefanAtWork\RedaktionscheckBundle\Element\ElementContent;
use StefanAtWork\RedaktionscheckBundle\Element\ElementReaderInterface;
use StefanAtWork\RedaktionscheckBundle\Element\ElementReaders;
use StefanAtWork\RedaktionscheckBundle\Pdf\PdfInfo;
use StefanAtWork\RedaktionscheckBundle\Pdf\PdfInspector;

final class ItemFactoryTest extends TestCase
{
    #[DataProvider('images')]
    public function testResolvesAlternativeTextsLikeContao(array $row, array $meta, Image $expected): void
    {
        $item = $this->create(['type' => 'image', 'singleSRC' => 'uuid', ...$row], meta: $meta);

        $this->assertEquals([$expected], $item->images);
    }

    public static function images(): iterable
    {
        $de = static fn (string $alt, string $link = ''): array => ['de' => ['alt' => $alt, 'link' => $link]];

        yield 'no metadata' => [[], [], new Image('a.jpg', '', altInFile: true)];
        yield 'file metadata' => [[], $de('Haus'), new Image('a.jpg', 'Haus', altInFile: true)];
        yield 'fallback language' => [[], ['en' => ['alt' => 'House']], new Image('a.jpg', 'House', altInFile: true)];
        yield 'first language wins although it is empty' => [[], [...$de(''), 'en' => ['alt' => 'House']], new Image('a.jpg', '', altInFile: true)];
        yield 'overwritten' => [['overwriteMeta' => 1, 'alt' => 'Villa'], $de('Haus'), new Image('a.jpg', 'Villa')];
        yield 'empty field does not overwrite' => [['overwriteMeta' => 1, 'alt' => ''], $de('Haus'), new Image('a.jpg', 'Haus', altInFile: true)];
        yield 'inactive field' => [['overwriteMeta' => 0, 'alt' => 'Villa'], [], new Image('a.jpg', '', altInFile: true)];
        yield 'empty on purpose' => [['overwriteMeta' => 1, 'alt' => '{{empty}}'], $de('Haus'), new Image('a.jpg', '', false, true)];
        yield 'empty on purpose but linked' => [['fullsize' => 1], $de('{{empty}}'), new Image('a.jpg', '', true, altInFile: true)];
        yield 'link in the metadata' => [[], $de('', '/ziel'), new Image('a.jpg', '', true, altInFile: true)];
    }

    public function testIgnoresFieldsOfAPreviousElementType(): void
    {
        $item = $this->create(['type' => 'html', 'headline' => serialize(['value' => 'Alt', 'unit' => 'h2']), 'html' => '<h3>Neu</h3>']);

        $this->assertCount(1, $item->headings);
        $this->assertSame('Neu', $item->headings[0]->text);
    }

    public function testOnlyReadsSectionHeadlinesInsideAnAccordion(): void
    {
        $row = ['type' => 'text', 'sectionHeadline' => serialize(['value' => 'Frage', 'unit' => 'h3'])];

        $this->assertCount(0, $this->create($row)->headings);
        $this->assertCount(1, $this->create($row, ['type' => 'accordion'])->headings);
    }

    public function testDecodesHeadlines(): void
    {
        $item = $this->create(['type' => 'headline', 'headline' => serialize(['value' => 'A &#40;b&#41;[nbsp]&amp; C', 'unit' => 'h1'])]);

        $this->assertSame('A (b) & C', $item->headings[0]->text);
        $this->assertSame(1, $item->headings[0]->level);
    }

    public function testUsesTheTextAsLabel(): void
    {
        $this->assertSame('Eins Zwei Drei', $this->create(['type' => 'text', 'text' => '<p>Eins</p><p>Zw<b>ei</b><br>Drei</p>'])->label);
    }

    #[DataProvider('embeds')]
    public function testDetectsAutoplay(array $row, bool $expected): void
    {
        $this->assertSame($expected, $this->create($row)->autoplayWithSound);
    }

    public static function embeds(): iterable
    {
        yield 'youtube' => [['type' => 'youtube', 'youtubeOptions' => serialize(['youtube_autoplay'])], true];
        yield 'youtube muted' => [['type' => 'youtube', 'youtubeOptions' => serialize(['youtube_autoplay', 'youtube_mute'])], false];
        yield 'after a click' => [['type' => 'youtube', 'splashImage' => 1, 'youtubeOptions' => serialize(['youtube_autoplay'])], false];
        yield 'vimeo' => [['type' => 'vimeo', 'vimeoOptions' => serialize(['vimeo_autoplay'])], true];
        yield 'player stored as JSON' => [['type' => 'player', 'playerOptions' => ['player_autoplay']], true];
        yield 'player muted' => [['type' => 'player', 'playerOptions' => ['player_autoplay', 'player_muted']], false];
    }

    public function testDetectsEmbedsWithoutTitle(): void
    {
        $this->assertTrue($this->create(['type' => 'youtube'])->embedWithoutTitle);
        $this->assertFalse($this->create(['type' => 'youtube', 'playerTitle' => 'Rundgang'])->embedWithoutTitle);
        $this->assertFalse($this->create(['type' => 'vimeo'])->embedWithoutTitle, 'The type has no field for the title');
    }

    public function testUsesTheAddressIfALinkHasNoText(): void
    {
        $this->assertSame('https://example.org', $this->create(['type' => 'hyperlink', 'url' => 'https://example.org'])->links[0]->name);
    }

    public function testAddsTheContentOfElementReaders(): void
    {
        $reader = new class() implements ElementReaderInterface {
            public function getColumns(): array
            {
                return ['my_data'];
            }

            public function supports(string $type): bool
            {
                return 'my_element' === $type;
            }

            public function read(array $row, ElementContent $content): void
            {
                $content->addHeading(3, 'A &amp; B');
                $content->addHeading(3, '');
                $content->addHtml($row['my_data']);
                $content->addLink('/ziel', 'Ziel');
                $content->addImages(['uuid']);
                $content->addImages(['uuid'], 'Villa');
                $content->addImages(['uuid'], '{{empty}}');
                $content->setLabel('Mein Element');
            }
        };

        $item = $this->create(['type' => 'my_element', 'my_data' => '<h4>C</h4>'], null, ['de' => ['alt' => 'Haus']], $reader);

        $this->assertSame(['A & B', 'C'], array_column($item->headings, 'text'));
        $this->assertSame(['Ziel'], array_column($item->links, 'name'));
        $this->assertSame(['Haus', 'Villa', ''], array_column($item->images, 'alt'));
        $this->assertSame([false, false, true], array_column($item->images, 'decorative'));
        $this->assertSame([false, false, false], array_column($item->images, 'certain'));
        $this->assertSame([true, false, false], array_column($item->images, 'altInFile'));
        $this->assertSame('Mein Element', $item->label);

        $this->assertSame([], $this->create(['type' => 'other', 'my_data' => '<h4>C</h4>'], null, [], $reader)->headings);
    }

    public function testCollectsPdfs(): void
    {
        $this->assertSame(['files/a.pdf'], array_keys($this->create(['type' => 'download', 'singleSRC' => 'uuid'])->pdfs));
        $this->assertSame(['files/a.pdf'], array_keys($this->create(['type' => 'downloads', 'multiSRC' => 'uuid'])->pdfs));
        $this->assertSame([], $this->create(['type' => 'gallery', 'multiSRC' => 'uuid'])->pdfs);
        $this->assertSame(['files/b.PDF'], array_keys($this->create(['type' => 'html', 'html' => '<a href="files/b.PDF">A</a><a href="files/b.PDF">A</a><a href="c.html">C</a>'])->pdfs));
    }

    /**
     * @param array<string, list<string>> $expected
     */
    #[DataProvider('formFields')]
    public function testReadsFormFields(array $row, array $expected, string $legend = ''): void
    {
        $item = $this->createFactory()->fromFormField(['id' => 1, 'name' => 'feld', 'invisible' => 0, ...$row], $legend);
        $properties = ['unlabelledFields', 'unlabelledGroups', 'missingAutocomplete'];

        $this->assertSame(
            array_values([...array_fill_keys($properties, []), ...$expected]),
            array_map(static fn (string $property): array => $item->$property, $properties),
        );
    }

    public static function formFields(): iterable
    {
        $options = static fn (string ...$labels): string => serialize(array_map(static fn (string $label): array => ['value' => 'x', 'label' => $label], $labels));

        yield 'labelled' => [['type' => 'text', 'label' => 'Thema'], []];
        yield 'nothing' => [['type' => 'text'], ['unlabelledFields' => ['feld']]];
        yield 'placeholder only' => [['type' => 'text', 'placeholder' => 'Ihr Thema'], ['unlabelledFields' => ['feld („Ihr Thema“)']]];
        yield 'placeholder of a previous type' => [['type' => 'select', 'placeholder' => 'Alt'], ['unlabelledFields' => ['feld']]];
        yield 'captcha has no name' => [['type' => 'captcha', 'name' => ''], ['unlabelledFields' => ['captcha']]];
        yield 'nothing to fill in' => [['type' => 'hidden'], []];
        yield 'own label' => [['type' => 'altcha'], []];
        yield 'fieldset' => [['type' => 'fieldsetStart'], []];
        yield 'email' => [['type' => 'text', 'label' => 'Kontakt', 'rgxp' => 'email'], ['missingAutocomplete' => ['Kontakt → email']]];
        yield 'by name' => [['type' => 'text', 'label' => 'Wo wohnen Sie?', 'name' => 'plz'], ['missingAutocomplete' => ['Wo wohnen Sie? → postal-code']]];
        yield 'by label' => [['type' => 'text', 'label' => 'Straße / Nr.'], ['missingAutocomplete' => ['Straße / Nr. → address-line1']]];
        yield 'several lines' => [['type' => 'textarea', 'label' => 'Anschrift'], ['missingAutocomplete' => ['Anschrift → street-address']]];
        yield 'has autocomplete' => [['type' => 'text', 'label' => 'Name', 'autocomplete' => 'name'], []];
        yield 'similar name' => [['type' => 'text', 'label' => 'Produktname'], []];
        yield 'single checkbox' => [['type' => 'checkbox', 'options' => $options('Ich stimme zu')], []];
        yield 'group without label' => [['type' => 'radio', 'options' => $options('Ja', 'Nein')], ['unlabelledGroups' => ['feld']]];
        yield 'group with label' => [['type' => 'radio', 'label' => 'Kommen Sie?', 'options' => $options('Ja', 'Nein')], []];
        yield 'group in a fieldset' => [['type' => 'radio', 'options' => $options('Ja', 'Nein')], [], 'Kommen Sie?'];
        yield 'numeric label' => [['type' => 'checkbox', 'options' => serialize([['value' => 'x', 'label' => 5]])], []];
        yield 'option without label' => [['type' => 'checkbox', 'options' => $options('')], ['unlabelledFields' => ['feld x']]];
    }

    public function testReadsTextsInForms(): void
    {
        $factory = $this->createFactory();

        $this->assertSame('A', $factory->fromFormField(['id' => 1, 'type' => 'explanation', 'invisible' => 0, 'text' => '<h2>A</h2>'], '')->headings[0]->text);
        $this->assertSame('B', $factory->fromFormField(['id' => 1, 'type' => 'html', 'invisible' => 0, 'html' => '<h2>B</h2>'], '')->headings[0]->text);
        $this->assertSame('C', $factory->fromForm(['id' => 1, 'confirmation' => '<h2>C</h2>'], 'Kontakt')->headings[0]->text);
    }

    private function create(array $row, array|null $parent = null, array $meta = [], ElementReaderInterface ...$readers): Item
    {
        return $this->createFactory($meta, ...$readers)->fromContentElement(['id' => 1, ...$row], $parent, ['de', 'en'], true, 'main');
    }

    public function testNamesTheFileOfMarkdown(): void
    {
        $this->assertSame('a.jpg', $this->create(['type' => 'markdown', 'markdownSource' => 'sourceFile', 'singleSRC' => 'uuid'])->contentFile);
        $this->assertSame('', $this->create(['type' => 'markdown', 'markdownSource' => 'sourceText', 'code' => 'A'])->contentFile);
    }

    public function testReadsUnusualMarkdown(): void
    {
        $this->assertCount(1, $this->create(['type' => 'markdown', 'code' => "## \xE4\xFF\n"])->headings);
        $this->assertCount(1, $this->create(['type' => 'markdown', 'code' => "## A\n\n".str_repeat('> ', 20000).'B'])->headings);
    }

    private function createFactory(array $meta = [], ElementReaderInterface ...$readers): ItemFactory
    {
        $files = $this->createStub(FileRepository::class);
        $files->method('find')->willReturn(['uuid' => 'uuid', 'path' => 'a.jpg', 'type' => 'file', 'extension' => 'jpg', 'meta' => $meta]);

        $files->method('findImages')->willReturn([$files->find('uuid')]);
        $files->method('findPdfs')->willReturn(['files/a.pdf']);
        $files->method('findLinkedPath')->willReturnArgument(0);

        $pdfs = $this->createStub(PdfInspector::class);
        $pdfs->method('inspect')->willReturnCallback(static fn (string $path): PdfInfo => new PdfInfo($path));

        $palettes = $this->createStub(PaletteInspector::class);
        $palettes->method('hasField')->willReturnCallback(static fn (string $type, string $field): bool => match ($field) {
            'headline' => 'html' !== $type,
            'text' => 'text' === $type,
            'label' => 'hidden' !== $type,
            'placeholder', 'autocomplete' => \in_array($type, ['text', 'textarea'], true),
            'playerTitle' => 'youtube' === $type,
            default => false,
        });

        return new ItemFactory(new HtmlParser(), $files, $palettes, new ElementReaders($readers), $pdfs);
    }
}
