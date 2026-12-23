<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Tests\Scan;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use StefanAtWork\RedaktionscheckBundle\Check\CheckInterface;
use StefanAtWork\RedaktionscheckBundle\Check\CheckRegistry;
use StefanAtWork\RedaktionscheckBundle\Check\DuplicatePageTitleCheck;
use StefanAtWork\RedaktionscheckBundle\Check\EmptyHeadingCheck;
use StefanAtWork\RedaktionscheckBundle\Check\FakeHeadingCheck;
use StefanAtWork\RedaktionscheckBundle\Check\Severity;
use StefanAtWork\RedaktionscheckBundle\Content\Area;
use StefanAtWork\RedaktionscheckBundle\Content\Heading;
use StefanAtWork\RedaktionscheckBundle\Content\Item;
use StefanAtWork\RedaktionscheckBundle\Content\Subject;
use StefanAtWork\RedaktionscheckBundle\Content\SubjectCollector;
use StefanAtWork\RedaktionscheckBundle\ImageText\ImageTextCollector;
use StefanAtWork\RedaktionscheckBundle\Scan\FindingRepository;
use StefanAtWork\RedaktionscheckBundle\Scan\Scanner;
use StefanAtWork\RedaktionscheckBundle\Scan\ScanResult;

final class ScannerTest extends TestCase
{
    /** @var list<array<string, int|string>> */
    private array $rows = [];

    /** @var array<string, string> */
    private array $renamed = [];

    public function testDoesNotRevealTheTitlesOfOtherPages(): void
    {
        $item = new Item('tl_page', 5);
        $item->sameTitleAs = [7 => 'Geheim'];
        $plain = sha1('duplicate_page_title|tl_page|5|Geheim (ID 7)');

        $this->scan([$item], [new DuplicatePageTitleCheck()]);
        $first = $this->rows[0]['fingerprint'];

        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $first);
        $this->assertNotSame($plain, $first);
        $this->assertSame([$plain => $first], $this->renamed);

        $this->scan([$item], [new DuplicatePageTitleCheck()], 'other secret');
        $this->assertNotSame($first, $this->rows[0]['fingerprint']);
    }

    public function testKeepsTheFingerprintsOfOtherFindings(): void
    {
        $item = new Item('tl_content', 3);
        $item->fakeHeadings = ['Leistungen'];

        $this->scan([$item], [new FakeHeadingCheck()]);

        $this->assertSame([sha1('fake_heading|tl_content|3|Leistungen')], array_column($this->rows, 'fingerprint'));
        $this->assertSame([], $this->renamed);
    }

    public function testKeepsTheConfirmations(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('transactional')->willReturnCallback(static fn (\Closure $callback) => $callback($connection));
        $connection->method('fetchFirstColumn')->willReturn(['old', 'other']);
        $connection->expects($this->once())->method('update')->with('tl_redaktionscheck_confirmation', ['fingerprint' => 'new'], ['fingerprint' => 'old']);

        (new FindingRepository($connection, new CheckRegistry([])))->replaceAll([], new ScanResult(0, 0, 0), ['old' => 'new', 'unconfirmed' => 'x']);
    }

    public function testContinuesAfterAnError(): void
    {
        $broken = $this->createStub(CheckInterface::class);
        $broken->method('getId')->willReturn('broken');
        $broken->method('getSeverity')->willReturn(Severity::Error);
        $broken->method('check')->willThrowException(new \TypeError('Unexpected value'));

        $item = new Item('tl_content', 3);
        $item->headings = [new Heading(2, '')];

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with($this->stringContains('broken'));

        $result = $this->scan([$item], [$broken, new EmptyHeadingCheck()], logger: $logger);

        $this->assertSame(1, $result->skipped);
        $this->assertSame(['empty_heading'], array_column($this->rows, 'checkId'));
    }

    public function testLimitsTheFindingsOfOneItem(): void
    {
        $first = new Item('tl_content', 3);
        $first->fakeHeadings = array_map(strval(...), range(1, 5000));
        $second = new Item('tl_content', 4);
        $second->fakeHeadings = ['A'];

        $this->scan([$first, $second], [new FakeHeadingCheck()]);

        $this->assertCount(101, $this->rows);
        $this->assertSame(4, $this->rows[100]['itemId']);
    }

    /**
     * @param list<Item>           $items
     * @param list<CheckInterface> $checks
     */
    private function scan(array $items, array $checks, string $secret = 'secret', LoggerInterface|null $logger = null): ScanResult
    {
        $subject = new Subject(Area::Article, 5, 5, 'Seite', 'Website', true);
        $subject->items = $items;

        $collector = $this->createStub(SubjectCollector::class);
        $collector->method('collect')->willReturn([$subject]);

        $repository = $this->createStub(FindingRepository::class);
        $repository->method('replaceAll')->willReturnCallback(function (array $rows, ScanResult $result, array $renamed): void {
            $this->rows = $rows;
            $this->renamed = $renamed;
        });

        return (new Scanner($collector, new CheckRegistry($checks), $repository, $this->createStub(ImageTextCollector::class), $secret, $logger))->scan();
    }
}
