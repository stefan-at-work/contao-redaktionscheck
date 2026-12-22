<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Tests\Pdf;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StefanAtWork\RedaktionscheckBundle\Pdf\PdfInfo;
use StefanAtWork\RedaktionscheckBundle\Pdf\PdfInspector;

final class PdfInspectorTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/redaktionscheck-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory.'/*'));
        rmdir($this->directory);
    }

    #[DataProvider('documents')]
    public function testReadsTheProperties(array $objects, bool $tagged, string|null $title, string $language, string $trailer = ''): void
    {
        $expected = new PdfInfo('a.pdf', true, $tagged, $title, $language);

        $this->assertEquals($expected, $this->inspect(self::withTable($objects, $trailer)), 'cross-reference table');

        if ('' === $trailer) {
            $this->assertEquals($expected, $this->inspect(self::withStreams($objects)), 'compressed objects');
        }
    }

    public static function documents(): iterable
    {
        $catalog = static fn (string $entries): array => [1 => "<< /Type /Catalog /Pages 9 0 R $entries >>", 2 => '<< >>', 3 => '<< /Type /StructTreeRoot /K [4 0 R] >>', 4 => '<< /S /Document >>'];

        yield 'nothing' => [$catalog(''), false, '', ''];
        yield 'complete' => [[2 => '<< /Title (Preis\(liste\) \344) >>'] + $catalog('/StructTreeRoot 3 0 R /MarkInfo << /Marked true >> /Lang (de-DE)'), true, 'Preis(liste) ä', 'de-DE'];
        yield 'UTF-16' => [[2 => "<< /Title <FEFF00DC0062006500720020> >>"] + $catalog('/Lang <FEFF00640065>'), false, 'Über', 'de'];
        yield 'empty values' => [[2 => '<< /Title ( ) >>'] + $catalog('/Lang ()'), false, '', ''];
        yield 'language of the structure' => [[4 => '<< /S /Document /Lang (fr) >>'] + $catalog('/StructTreeRoot 3 0 R'), true, '', 'fr'];
        yield 'dangling structure' => [$catalog('/StructTreeRoot 77 0 R'), false, '', ''];
        yield 'title in the metadata' => [[5 => ['<< /Type /Metadata', '<x:xmpmeta><dc:title><rdf:Alt><rdf:li xml:lang="x-default">A &amp; B</rdf:li></rdf:Alt></dc:title></x:xmpmeta>']] + $catalog('/Metadata 5 0 R'), false, 'A & B', ''];
        yield 'encrypted' => [[2 => '<< /Title (x9%) >>'] + $catalog('/Lang (y)'), false, null, 'y', '/Encrypt 8 0 R'];
    }

    public function testUsesTheNewestVersionOfAnObject(): void
    {
        $pdf = self::withTable([1 => '<< /Type /Catalog >>', 2 => '<< /Title (Alt) >>']);
        preg_match('/startxref\n(\d+)/', $pdf, $match);
        $offset = \strlen($pdf);
        $pdf .= "2 0 obj\n<< /Title (Neu) >>\nendobj\n";
        $table = \strlen($pdf);
        $pdf .= \sprintf("xref\n2 1\n%010d 00000 n \ntrailer\n<< /Size 3 /Root 1 0 R /Info 2 0 R /Prev %d >>\nstartxref\n%d\n%%%%EOF", $offset, $match[1], $table);

        $this->assertSame('Neu', $this->inspect($pdf)?->title);
    }

    public function testSupportsDataBeforeTheHeader(): void
    {
        $this->assertSame('A', $this->inspect("junk\n".self::withTable([1 => '<< /Type /Catalog >>', 2 => '<< /Title (A) >>']))?->title);
    }

    #[DataProvider('damagedFiles')]
    public function testReportsDamagedFiles(string $pdf): void
    {
        $this->assertEquals(new PdfInfo('a.pdf', false, title: null), $this->inspect($pdf));
    }

    public static function damagedFiles(): iterable
    {
        $pdf = self::withTable([1 => '<< /Type /Catalog >>', 2 => '<< >>']);

        yield 'empty' => [''];
        yield 'text' => ['Hello'];
        yield 'cut off' => [substr($pdf, 0, -60)];
        yield 'wrong offset' => [preg_replace('/startxref\n\d+/', "startxref\n99999", $pdf)];
        yield 'wrong catalog' => [self::withTable([1 => '<< /Type /Pages >>', 2 => '<< >>'])];
        yield 'circular reference' => [self::withTable([1 => '1 0 R', 2 => '<< >>'])];
        yield 'nested too deep' => [self::withTable([1 => str_repeat('[', 5000), 2 => '<< >>'])];
        yield 'encrypted objects' => [str_replace('/Root', '/Encrypt 7 0 R /Root', self::withStreams([1 => '<< /Type /Catalog >>', 2 => '<< >>']))];
    }

    public function testIgnoresMissingFiles(): void
    {
        $this->assertNull((new PdfInspector($this->directory))->inspect('missing.pdf'));
    }

    private function inspect(string $pdf): PdfInfo|null
    {
        file_put_contents($this->directory.'/a.pdf', $pdf);

        return (new PdfInspector($this->directory))->inspect('a.pdf');
    }

    /**
     * @param array<int, string|array{string, string}> $objects
     */
    private static function withTable(array $objects, string $trailer = ''): string
    {
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $table = "xref\n0 1\n0000000000 65535 f \n";

        foreach ($objects as $number => $object) {
            $table .= \sprintf("%d 1\n%010d 00000 n \n", $number, \strlen($pdf));
            $pdf .= "$number 0 obj\n".self::object($object)."\nendobj\n";
        }

        return $pdf.$table."trailer\n<< /Size 10 /Root 1 0 R /Info 2 0 R $trailer >>\nstartxref\n".\strlen($pdf)."\n%%EOF\n";
    }

    /**
     * Uses object streams and a cross-reference stream with a PNG predictor.
     *
     * @param array<int, string|array{string, string}> $objects
     */
    private static function withStreams(array $objects): string
    {
        $pdf = "%PDF-1.7\n";
        $header = '';
        $body = '';
        $entries = array_fill(0, 22, [0, 0, 0]);
        $index = 0;

        foreach ($objects as $number => $object) {
            if (\is_array($object)) {
                $entries[$number] = [1, \strlen($pdf), 0];
                $pdf .= "$number 0 obj\n".self::object($object)."\nendobj\n";

                continue;
            }

            $entries[$number] = [2, 20, $index++];
            $header .= $number.' '.\strlen($body).' ';
            $body .= $object."\n";
        }

        $entries[20] = [1, \strlen($pdf), 0];
        $pdf .= "20 0 obj\n".self::object(["<< /Type /ObjStm /N $index /First ".\strlen($header), $header.$body], true)."\nendobj\n";
        $entries[21] = [1, \strlen($pdf), 0];

        $rows = '';
        $previous = array_fill(0, 5, 0);

        foreach ($entries as $entry) {
            $row = array_values(unpack('C*', pack('Cnn', ...$entry)));
            $rows .= \chr(2).pack('C*', ...array_map(static fn (int $a, int $b): int => $a - $b & 255, $row, $previous));
            $previous = $row;
        }

        $start = \strlen($pdf);

        return $pdf."21 0 obj\n".self::object(['<< /Type /XRef /Size 22 /W [1 2 2] /Root 1 0 R /Info 2 0 R /DecodeParms << /Predictor 12 /Columns 5 >>', $rows], true)."\nendobj\nstartxref\n$start\n%%EOF\n";
    }

    private static function object(array|string $object, bool $compress = false): string
    {
        if (\is_string($object)) {
            return $object;
        }

        $data = $compress ? gzcompress($object[1]) : $object[1];

        return $object[0].($compress ? ' /Filter /FlateDecode' : '').' /Length '.\strlen($data)." >>\nstream\n$data\nendstream";
    }
}
