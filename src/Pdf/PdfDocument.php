<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Pdf;

/**
 * Finds objects in a PDF file with the help of its cross-reference table. Only reads the
 * parts that are needed, so the size of the file does not matter.
 */
final class PdfDocument
{
    private const MAX_STREAM_LENGTH = 8 * 1024 * 1024;
    private const MAX_TABLE_LENGTH = 16 * 1024 * 1024;
    private const MAX_OBJECTS = 500000;

    /** Cross-reference streams have a few bytes per row */
    private const MAX_COLUMNS = 1024;

    /** @var array<string, mixed> */
    public readonly array $trailer;

    /** @var resource */
    private $file;

    /** The position of the header, because some files start with other data */
    private int $start;

    private int $size;

    /** @var array<int, int|null> Position of the object, or the number of its object stream */
    private array $objects = [];

    /** @var array<int, int> Index of the object in its object stream */
    private array $compressed = [];

    /** @var array<int, array{string, list<int>}|null> Null while the stream is being read */
    private array $objectStreams = [];

    private readonly PdfBudget $budget;

    public function __construct(string $path)
    {
        $this->file = @fopen($path, 'r') ?: throw new PdfException('Cannot open the file.');
        $this->budget = new PdfBudget();
        $this->size = (int) (fstat($this->file)['size'] ?? 0);
        $start = strpos($this->bytes(0, 1024), '%PDF-');

        if (false === $start) {
            throw new PdfException('Not a PDF file.');
        }

        $this->start = $start;
        $tail = $this->bytes(max(0, $this->size - 2048), 2048);

        if (!preg_match_all('/startxref\s+(\d+)/', $tail, $matches)) {
            throw new PdfException('The cross-reference table is missing.');
        }

        $this->trailer = $this->readReferences((int) end($matches[1]));
    }

    public function __destruct()
    {
        if (isset($this->file) && \is_resource($this->file)) {
            fclose($this->file);
        }
    }

    public function isEncrypted(): bool
    {
        return isset($this->trailer['Encrypt']);
    }

    /**
     * Follows references until there is a value.
     */
    public function resolve(mixed $value): mixed
    {
        for ($i = 0; $value instanceof PdfReference; ++$i) {
            if ($i > 10) {
                throw new PdfException('Circular reference.');
            }

            $value = $this->object($value->number)[0];
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    public function dictionary(mixed $value): array
    {
        $value = $this->resolve($value);

        return \is_array($value) ? $value : [];
    }

    public function stream(PdfReference $reference): string
    {
        [$dictionary, $position] = $this->object($reference->number);

        return $this->decode(\is_array($dictionary) ? $dictionary : [], $position);
    }

    /**
     * Reads all cross-reference sections, the newest first.
     *
     * @return array<string, mixed>
     */
    private function readReferences(int $position): array
    {
        $trailer = [];
        $positions = [$position];
        $seen = [];

        while (null !== $position = array_shift($positions)) {
            if (isset($seen[$position])) {
                continue;
            }

            $this->validatePosition($position);
            $seen[$position] = true;
            $isTable = str_starts_with(ltrim($this->bytes($this->start + $position, 64), "\0\t\n\f\r "), 'xref');
            $section = $isTable ? $this->readTable($position) : $this->readReferenceStream($position);
            $trailer += $section;

            foreach (['XRefStm', 'Prev'] as $key) {
                if (\is_int($section[$key] ?? null)) {
                    $positions[] = $section[$key];
                }
            }
        }

        return $trailer;
    }

    /**
     * @return array<string, mixed>
     */
    private function readTable(int $position): array
    {
        $data = '';

        do {
            $chunk = $this->bytes($this->start + $position + \strlen($data), 65536);
            $data .= $chunk;
            $end = strpos($data, 'trailer', max(0, \strlen($data) - \strlen($chunk) - 10));
        } while (false === $end && '' !== $chunk && \strlen($data) < self::MAX_TABLE_LENGTH);

        if (false === $end) {
            throw new PdfException('The trailer is missing.');
        }

        $offset = (int) strpos($data, 'xref') + 4;

        while (preg_match('/\G\s*(\d+)\s+(\d+)\s+(?=\d{10}\s)/', $data, $match, 0, $offset)) {
            $offset += \strlen($match[0]);
            $number = (int) $match[1];

            for ($i = 0; $i < (int) $match[2] && preg_match('/\G(\d{10})\s(\d{5})\s([nf])\s*/', $data, $entry, 0, $offset); ++$i) {
                $offset += \strlen($entry[0]);

                // Some programs start with 1 although the first entry belongs to object 0
                if (0 === $i && 1 === $number && 'f' === $entry[3] && '65535' === $entry[2]) {
                    $number = 0;
                }

                $this->register($number + $i, 'n' === $entry[3] ? (int) $entry[1] : null);
            }
        }

        // The dictionary can be longer than the data that has been read so far
        $trailer = $this->lexer($this->bytes($this->start + $position + $end + 7, 65536))->value();

        return \is_array($trailer) ? $trailer : throw new PdfException('The trailer is invalid.');
    }

    /**
     * @return array<string, mixed>
     */
    private function readReferenceStream(int $position): array
    {
        [$dictionary, $streamPosition] = $this->readObject($position);

        if (!\is_array($dictionary) || '/XRef' !== ($dictionary['Type'] ?? null) || !\is_array($dictionary['W'] ?? null) || 3 !== \count($dictionary['W'])) {
            throw new PdfException('The cross-reference stream is invalid.');
        }

        $widths = $dictionary['W'];
        $index = $dictionary['Index'] ?? [0, $dictionary['Size'] ?? 0];

        // Seven bytes are the most that always fit into an integer
        if (!\is_array($index) || $widths !== array_filter($widths, static fn (mixed $width): bool => \is_int($width) && $width >= 0 && $width <= 7)) {
            throw new PdfException('The cross-reference stream is invalid.');
        }

        $length = array_sum($widths);

        if ($length < 1 || $index !== array_filter($index, static fn (mixed $number): bool => \is_int($number) && $number >= 0 && $number <= 0xFFFFFFFF)) {
            throw new PdfException('The cross-reference stream is invalid.');
        }

        $data = $this->decode($dictionary, $streamPosition);
        $offset = 0;

        foreach (array_chunk($index, 2) as $range) {
            for ($i = 0; $i < ($range[1] ?? 0) && $offset + $length <= \strlen($data); ++$i) {
                $type = $widths[0] ? $this->number($data, $offset, $widths[0]) : 1;
                $second = $this->number($data, $offset + $widths[0], $widths[1]);
                $third = $this->number($data, $offset + $widths[0] + $widths[1], $widths[2]);
                $offset += $length;

                $this->register($range[0] + $i, 0 === $type ? null : $second, 2 === $type ? $third : null);
            }
        }

        return $dictionary;
    }

    /**
     * @param int|null $position Null if the object has been deleted, otherwise its position or the number of its object stream
     * @param int|null $index    The index in the object stream
     */
    private function register(int $number, int|null $position, int|null $index = null): void
    {
        $this->budget->spend(32);

        // Newer sections come first
        if (\array_key_exists($number, $this->objects)) {
            return;
        }

        if (\count($this->objects) >= self::MAX_OBJECTS) {
            throw new PdfException('The file has too many objects.');
        }

        $this->objects[$number] = $position;

        if (null !== $index) {
            $this->compressed[$number] = $index;
        }
    }

    /**
     * @return array{mixed, int} The value and the position of its stream
     */
    private function object(int $number): array
    {
        if (null === $position = $this->objects[$number] ?? null) {
            return [null, 0];
        }

        if (!isset($this->compressed[$number])) {
            return $this->readObject($position, $number);
        }

        [$data, $offsets] = $this->objectStream($position);

        return [$this->lexer($data, $offsets[$this->compressed[$number]] ?? throw new PdfException('The object is missing.'))->value(), 0];
    }

    /**
     * @return array{string, list<int>}
     */
    private function objectStream(int $number): array
    {
        if (!isset($this->objectStreams[$number])) {
            // The length of the stream can be stored in the stream itself
            if (\array_key_exists($number, $this->objectStreams)) {
                throw new PdfException('Circular reference.');
            }

            $this->objectStreams[$number] = null;

            if ($this->isEncrypted() || isset($this->compressed[$number]) || !isset($this->objects[$number])) {
                throw new PdfException('The object stream cannot be read.');
            }

            [$dictionary, $position] = $this->readObject($this->objects[$number], $number);

            if (!\is_array($dictionary)) {
                throw new PdfException('The object stream is invalid.');
            }

            $data = $this->decode($dictionary, $position);
            $count = $this->resolve($dictionary['N'] ?? 0);
            $first = $this->resolve($dictionary['First'] ?? 0);

            if (!\is_int($count) || !\is_int($first)) {
                throw new PdfException('The object stream is invalid.');
            }

            $lexer = $this->lexer($data);
            $offsets = [];

            for ($i = 0; $i < $count; ++$i) {
                $lexer->integer();
                $offsets[] = $this->validateOffset($first + $lexer->integer(), \strlen($data));
            }

            $this->objectStreams[$number] = [$data, $offsets];
        }

        return $this->objectStreams[$number];
    }

    /**
     * @return array{mixed, int}
     */
    private function readObject(int $position, int|null $number = null): array
    {
        $this->validatePosition($position);
        $position += $this->start;

        // Most objects are small, so only read more if it is necessary
        foreach ([4096, 262144, 2097152] as $length) {
            try {
                $lexer = $this->lexer($data = $this->bytes($position, $length));
                $found = $lexer->integer();
                $lexer->integer();

                if (!$lexer->accept('obj') || null !== $number && $number !== $found) {
                    break;
                }

                $value = $lexer->value();

                if (!$lexer->accept('stream')) {
                    return [$value, 0];
                }

                $offset = $lexer->position();
                $offset += "\r" === ($data[$offset] ?? '') ? 1 : 0;
                $offset += "\n" === ($data[$offset] ?? '') ? 1 : 0;

                return [$value, $position + $offset];
            } catch (PdfException $exception) {
                if (\strlen($data) < $length) {
                    throw $exception;
                }
            }
        }

        throw new PdfException('The object is invalid.');
    }

    /**
     * @param array<string, mixed> $dictionary
     */
    private function decode(array $dictionary, int $position): string
    {
        $length = $this->resolve($dictionary['Length'] ?? null);

        if (0 === $position || !\is_int($length) || $length < 0 || $length > self::MAX_STREAM_LENGTH) {
            throw new PdfException('The stream is invalid.');
        }

        $data = $this->bytes($position, $length);
        $filters = (array) $this->resolve($dictionary['Filter'] ?? []);

        if (!$filters) {
            return $data;
        }

        if (['/FlateDecode'] !== $filters) {
            throw new PdfException('The compression is not supported.');
        }

        $data = @gzuncompress($data, self::MAX_STREAM_LENGTH);

        if (false === $data) {
            throw new PdfException('The stream cannot be decompressed.');
        }

        // Compressed data can be a thousand times longer
        $this->budget->spend(4 * \strlen($data));

        $parameters = $this->resolve($dictionary['DecodeParms'] ?? []);
        $parameters = $this->dictionary(\is_array($parameters) && array_is_list($parameters) ? $parameters[0] ?? [] : $parameters);

        $predictor = $this->resolve($parameters['Predictor'] ?? 1);

        if (!\is_int($predictor) || $predictor > 1 && $predictor < 10) {
            throw new PdfException('The compression is not supported.');
        }

        return $predictor < 2 ? $data : $this->unpredict($data, $parameters);
    }

    /**
     * Reverts the PNG filters for rows with one byte per column.
     *
     * @param array<string, mixed> $parameters
     */
    private function unpredict(string $data, array $parameters): string
    {
        $columns = $this->resolve($parameters['Columns'] ?? 1);

        if (
            !\is_int($columns) || $columns < 1 || $columns > self::MAX_COLUMNS
            || 1 !== $this->resolve($parameters['Colors'] ?? 1)
            || 8 !== $this->resolve($parameters['BitsPerComponent'] ?? 8)
        ) {
            throw new PdfException('The compression is not supported.');
        }

        $this->budget->spend(8 * \strlen($data));

        $result = '';
        $previous = array_fill(0, $columns, 0);

        for ($offset = 0, $end = \strlen($data); $offset < $end; $offset += $columns + 1) {
            $filter = \ord($data[$offset]);
            $bytes = [];
            $left = $upLeft = 0;

            for ($i = 0; $i < $columns && $offset + $i + 1 < $end; ++$i) {
                $up = $previous[$i];

                $left = (\ord($data[$offset + $i + 1]) + match ($filter) {
                    0 => 0,
                    1 => $left,
                    2 => $up,
                    3 => intdiv($left + $up, 2),
                    4 => $this->paeth($left, $up, $upLeft),
                    default => throw new PdfException('The compression is not supported.'),
                }) & 255;

                $bytes[] = $left;
                $upLeft = $up;
            }

            $result .= pack('C*', ...$bytes);
            $previous = array_pad($bytes, $columns, 0);
        }

        return $result;
    }

    private function paeth(int $left, int $up, int $upLeft): int
    {
        $estimate = $left + $up - $upLeft;
        $distances = [abs($estimate - $left), abs($estimate - $up), abs($estimate - $upLeft)];

        return [$left, $up, $upLeft][array_search(min($distances), $distances, true)];
    }

    private function number(string $data, int $offset, int $width): int
    {
        $number = 0;

        for ($i = 0; $i < $width; ++$i) {
            $number = $number << 8 | \ord($data[$offset + $i]);
        }

        return $number;
    }

    private function lexer(string $data, int $offset = 0): PdfLexer
    {
        return new PdfLexer($data, $offset, $this->budget);
    }

    private function validatePosition(int $position): void
    {
        $this->validateOffset($position, $this->size);
    }

    private function validateOffset(float|int $offset, int $length): int
    {
        // The sum of two large integers is a float
        return \is_int($offset) && $offset >= 0 && $offset <= $length ? $offset : throw new PdfException('The position is invalid.');
    }

    private function bytes(int $position, int $length): string
    {
        if ($length < 1 || 0 !== fseek($this->file, $position)) {
            return '';
        }

        $data = (string) stream_get_contents($this->file, $length);
        $this->budget->spend(\strlen($data));

        return $data;
    }
}
