<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Tests\Check;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StefanAtWork\RedaktionscheckBundle\Check;
use StefanAtWork\RedaktionscheckBundle\Check\CheckInterface;
use StefanAtWork\RedaktionscheckBundle\Check\CheckRegistry;
use StefanAtWork\RedaktionscheckBundle\Content\Area;
use StefanAtWork\RedaktionscheckBundle\Content\Heading;
use StefanAtWork\RedaktionscheckBundle\Content\Image;
use StefanAtWork\RedaktionscheckBundle\Content\Item;
use StefanAtWork\RedaktionscheckBundle\Content\Link;
use StefanAtWork\RedaktionscheckBundle\Content\Subject;
use StefanAtWork\RedaktionscheckBundle\Pdf\PdfInfo;
use Symfony\Component\Yaml\Yaml;

final class CheckTest extends TestCase
{
    /**
     * @param list<string> $expected
     */
    #[DataProvider('imageChecks')]
    public function testImages(CheckInterface $check, Image $image, array $expected): void
    {
        $item = new Item('tl_content', 1);
        $item->images[] = $image;

        $this->assertViolations($expected, $check, $item);
    }

    public static function imageChecks(): iterable
    {
        $missing = new Check\MissingAltTextCheck();
        yield [$missing, new Image('a.jpg', ''), ['a.jpg']];
        yield [$missing, new Image('a.jpg', 'Haus'), []];
        yield [$missing, new Image('a.jpg', '', decorative: true), []];
        yield [$missing, new Image('a.jpg', '', linked: true), []];

        $linked = new Check\UnnamedImageLinkCheck();
        yield [$linked, new Image('a.jpg', '', linked: true), ['a.jpg']];
        yield [$linked, new Image('a.jpg', 'Zur Startseite', linked: true), []];
        yield [$linked, new Image('a.jpg', ''), []];

        $poor = new Check\PoorAltTextCheck(50);

        foreach (['team.jpg', 'IMG_1234', 'DSC 0042', 'team_foto_final', 'Bild von einem Haus', 'Ein Foto von uns', 'Image of a house', str_repeat('a ', 30)] as $alt) {
            yield $alt => [$poor, new Image('a.jpg', $alt), [$alt]];
        }

        foreach (['', 'Haus', 'Bildung für alle', 'Fotografin bei der Arbeit', 'Team 2026'] as $alt) {
            yield 'good: '.$alt => [$poor, new Image('a.jpg', $alt), []];
        }
    }

    #[DataProvider('imageTexts')]
    public function testImageTexts(string $text, bool $expected): void
    {
        $item = new Item('tl_content', 1);
        $item->imageTexts['files/a.jpg'] = $text;

        $this->assertViolations($expected ? ['a.jpg: '.$text] : [], new Check\ImageOfTextCheck(), $item);
    }

    public static function imageTexts(): iterable
    {
        foreach (['Sommerfest am 12. Juli', 'Sommerfest am 12.', 'Winter Sale bis 50 %', 'Tag der offenen Tür'] as $text) {
            yield $text => [$text, true];
        }

        foreach (['ACME', 'Muster GmbH', '20 30 40 50', 'AB 12 CD'] as $text) {
            yield $text => [$text, false];
        }
    }

    #[DataProvider('linkTexts')]
    public function testLinkTexts(CheckInterface $check, string $name, bool $expected): void
    {
        $item = new Item('tl_content', 1);
        $item->links[] = new Link($name, '/a');

        $this->assertCount((int) $expected, iterator_to_array($check->check($this->subject($item)), false));
    }

    public static function linkTexts(): iterable
    {
        $vague = new Check\VagueLinkTextCheck(['Zur Seite']);

        foreach (['hier', 'Hier!', 'mehr …', '» Weiterlesen', 'zur seite', 'Click here'] as $text) {
            yield $text => [$vague, $text, true];
        }

        foreach (['', 'Preisliste ansehen', 'Mehr über unser Team'] as $text) {
            yield 'good: '.$text => [$vague, $text, false];
        }

        yield [new Check\BareUrlLinkCheck(), 'https://example.org/a', true];
        yield [new Check\BareUrlLinkCheck(), 'www.example.org', true];
        yield [new Check\BareUrlLinkCheck(), 'Website von https://example.org', false];
        yield [new Check\EmptyLinkCheck(), '', true];
        yield [new Check\EmptyLinkCheck(), 'Start', false];
    }

    public function testEmptyLinkCheckIgnoresImages(): void
    {
        $item = new Item('tl_content', 1);
        $item->links[] = new Link('', '/a', true);

        $this->assertViolations([], new Check\EmptyLinkCheck(), $item);
    }

    public function testFindsLinksWithTheSameTextButDifferentTargets(): void
    {
        $first = new Item('tl_content', 1);
        $first->links = [new Link('Preise', '/a'), new Link('hier', '/x'), new Link('Kontakt', '{{link_url::1}}')];
        $second = new Item('tl_content', 2);
        $second->links = [new Link('preise', '/a/'), new Link('Preise', '/b'), new Link('hier', '/y'), new Link('Kontakt', '{{link_url::1|absolute}}')];

        $this->assertViolations(['Preise → /b'], new Check\AmbiguousLinkTextCheck(new Check\VagueLinkTextCheck()), $first, $second);
    }

    public function testFindsSkippedHeadingLevelsPerSequence(): void
    {
        $first = new Item('tl_content', 1);
        $first->headings = [new Heading(3, 'Start'), new Heading(2, 'A')];
        $aside = new Item('tl_content', 2, sequence: 'left');
        $aside->headings = [new Heading(4, 'Randspalte')];
        $second = new Item('tl_content', 3);
        $second->headings = [new Heading(5, ''), new Heading(4, 'B'), new Heading(2, 'C'), new Heading(3, 'D')];

        $this->assertViolations(['h2 → h4: B'], new Check\SkippedHeadingLevelCheck(), $first, $aside, $second);
    }

    public function testReportsEveryAdditionalMainHeading(): void
    {
        $item = new Item('tl_content', 1);
        $item->headings = [new Heading(1, 'A'), new Heading(2, 'B'), new Heading(1, 'C'), new Heading(1, '')];

        $this->assertViolations(['C'], new Check\MultipleMainHeadingsCheck(), $item);
        $this->assertViolations(['h1'], new Check\EmptyHeadingCheck(), $item);
    }

    #[DataProvider('properties')]
    public function testReportsProperties(CheckInterface $check, string $property, array|bool $value, string $expected): void
    {
        $item = new Item('tl_content', 1, label: 'Label');

        $this->assertViolations([], $check, $item);

        $item->$property = $value;

        $this->assertViolations([$expected], $check, $item);
    }

    public static function properties(): iterable
    {
        yield [new Check\TableWithoutHeaderCheck(), 'tablesWithoutHeader', ['A | B'], 'A | B'];
        yield [new Check\FakeHeadingCheck(), 'fakeHeadings', ['A'], 'A'];
        yield [new Check\FakeListCheck(), 'fakeLists', ['- A'], '- A'];
        yield [new Check\UnlabelledFieldCheck(), 'unlabelledFields', ['a'], 'a'];
        yield [new Check\UnlabelledGroupCheck(), 'unlabelledGroups', ['a'], 'a'];
        yield [new Check\MissingAutocompleteCheck(), 'missingAutocomplete', ['A → name'], 'A → name'];
        yield [new Check\LowContrastCheck(), 'lowContrast', ['A'], 'A'];
        yield [new Check\SmallTextCheck(), 'smallText', ['A'], 'A'];
        yield [new Check\DuplicatePageTitleCheck(), 'sameTitleAs', [5 => 'A', 7 => 'B (ID 5), C'], 'A (ID 5), B (ID 5), C (ID 7)'];
        yield [new Check\MissingCaptionsCheck(), 'videoWithoutCaptions', true, 'Label'];
        yield [new Check\AutoplayWithSoundCheck(), 'autoplayWithSound', true, 'Label'];
        yield [new Check\AutoRotatingSliderCheck(), 'autoRotatingSlider', true, 'Label'];
        yield [new Check\EmbedWithoutTitleCheck(), 'embedWithoutTitle', true, 'Label'];
    }

    /**
     * @param list<CheckInterface> $expected
     */
    #[DataProvider('pdfs')]
    public function testChecksPdfs(PdfInfo $pdf, array $expected, string $excerpt = 'a.pdf'): void
    {
        $item = new Item('tl_content', 1);
        $item->pdfs = ['a.pdf' => $pdf];

        foreach ([Check\UnreadablePdfCheck::class, Check\UntaggedPdfCheck::class, Check\MissingPdfTitleCheck::class, Check\MissingPdfLanguageCheck::class] as $class) {
            $this->assertViolations(\in_array($class, $expected, true) ? [$excerpt] : [], new $class(), $item);
        }
    }

    public static function pdfs(): iterable
    {
        yield 'good' => [new PdfInfo('a.pdf', true, true, 'Preise', 'de'), []];
        yield 'unknown title' => [new PdfInfo('a.pdf', true, true, null, 'de'), []];
        yield 'unreadable' => [new PdfInfo('a.pdf', false), [Check\UnreadablePdfCheck::class]];
        yield 'only reported once without structure' => [new PdfInfo('a.pdf'), [Check\UntaggedPdfCheck::class]];
        yield 'no title and language' => [new PdfInfo('a.pdf', true, true), [Check\MissingPdfTitleCheck::class, Check\MissingPdfLanguageCheck::class]];
        yield 'file name' => [new PdfInfo('a.pdf', true, true, 'Preise.docx', 'de'), [Check\MissingPdfTitleCheck::class], 'a.pdf („Preise.docx“)'];
        yield 'program' => [new PdfInfo('a.pdf', true, true, 'Microsoft Word - Preise', 'de'), [Check\MissingPdfTitleCheck::class], 'a.pdf („Microsoft Word - Preise“)'];
    }

    public function testNamesTheFilesThatAreDescribed(): void
    {
        $item = new Item('tl_content', 1);
        $item->pdfs = ['a.pdf' => new PdfInfo('a.pdf', false)];
        $item->imageTexts = ['a.jpg' => 'Tag der offenen Tür'];
        $item->sameTitleAs = [5 => 'A'];

        $sources = fn (CheckInterface $check, Item $item): array => [...$check->check($this->subject($item))][0]->sourceFiles;

        $this->assertSame(['a.pdf'], $sources(new Check\UnreadablePdfCheck(), $item));
        $this->assertSame(['a.jpg'], $sources(new Check\ImageOfTextCheck(), $item));
        $this->assertSame([5 => 'A'], [...(new Check\DuplicatePageTitleCheck())->check($this->subject($item))][0]->relatedPages);

        // The alternative text belongs to the file or to the element
        $item->images = [Image::fromFile('b.jpg', '', 'IMG_1')];
        $this->assertSame(['b.jpg'], $sources(new Check\PoorAltTextCheck(), $item));
        $item->images = [Image::fromFile('b.jpg', 'IMG_1', '')];
        $this->assertSame([], $sources(new Check\PoorAltTextCheck(), $item));

        // The element can only solve the problem if it has a field for the text
        $item->images = [Image::fromFile('b.jpg', '', '')];
        $this->assertSame([], $sources(new Check\MissingAltTextCheck(), $item));
        $item->images = [Image::fromFile('b.jpg', '', '', fileOnly: true)];
        $this->assertSame(['b.jpg'], $sources(new Check\MissingAltTextCheck(), $item));
    }

    public function testLinksTheFileIfItContainsTheAlternativeText(): void
    {
        $item = new Item('tl_content', 1);
        $item->images = [new Image('a.jpg', 'IMG_1', altInFile: true), new Image('b.jpg', 'IMG_2')];

        $violations = iterator_to_array((new Check\PoorAltTextCheck())->check($this->subject($item)), false);

        $this->assertSame(['a.jpg', ''], array_map(static fn ($violation) => $violation->file, $violations));
    }

    public function testAllChecksAreUniqueAndTranslated(): void
    {
        $checks = [];

        foreach (glob(__DIR__.'/../../src/Check/*Check.php') as $file) {
            $class = 'StefanAtWork\RedaktionscheckBundle\Check\\'.basename($file, '.php');
            $checks[] = Check\AmbiguousLinkTextCheck::class === $class ? new $class(new Check\VagueLinkTextCheck()) : new $class();
        }

        $ids = array_keys((new CheckRegistry($checks))->all());

        $this->assertCount(29, $ids);

        foreach (['de', 'en'] as $language) {
            $messages = Yaml::parseFile(__DIR__."/../../translations/redaktionscheck.$language.yaml");

            foreach ($ids as $id) {
                $this->assertArrayHasKey("check.$id.title", $messages);
                $this->assertArrayHasKey("check.$id.help", $messages);
            }
        }
    }

    /**
     * @param list<string> $expected
     */
    private function assertViolations(array $expected, CheckInterface $check, Item ...$items): void
    {
        $violations = iterator_to_array($check->check($this->subject(...$items)), false);

        $this->assertSame($expected, array_map(static fn ($violation) => $violation->excerpt, $violations));
    }

    private function subject(Item ...$items): Subject
    {
        $subject = new Subject(Area::Article, 1, 1, 'Seite', 'Website', true);
        $subject->items = $items;

        return $subject;
    }
}
