<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Pdf;

/**
 * Reads the basic data types of a PDF file. Names start with a slash and strings with
 * an opening parenthesis, so that they can be told apart.
 */
final class PdfLexer
{
    private const MAX_DEPTH = 50;

    /** A list or dictionary needs much more memory than its few bytes in the file */
    private const CONTAINER_COSTS = 512;

    private const WHITESPACE = "\0\t\n\f\r ";
    private const DELIMITERS = "\0\t\n\f\r ()<>[]{}/%";

    public function __construct(
        private readonly string $data,
        private int $position = 0,
        private readonly PdfBudget $budget = new PdfBudget(),
    ) {
    }

    public function position(): int
    {
        return $this->position;
    }

    /**
     * Skips the keyword if it comes next.
     */
    public function accept(string $keyword): bool
    {
        $this->skipWhitespace();

        if (0 !== substr_compare($this->data, $keyword, $this->position, \strlen($keyword))) {
            return false;
        }

        $this->position += \strlen($keyword);

        return true;
    }

    public function integer(): int
    {
        $value = $this->value();

        return \is_int($value) ? $value : throw new PdfException('Expected an integer.');
    }

    /**
     * @return array<int|string, mixed>|PdfReference|bool|float|int|string|null
     */
    public function value(int $depth = 0): PdfReference|array|bool|float|int|string|null
    {
        if ($depth > self::MAX_DEPTH) {
            throw new PdfException('Too many nested values.');
        }

        $this->budget->spend(64);
        $this->skipWhitespace();

        if ($this->accept('<<')) {
            return $this->dictionary($depth);
        }

        return match ($this->data[$this->position] ?? throw new PdfException('Unexpected end of data.')) {
            '[' => $this->list($depth),
            '/' => $this->name(),
            '(' => $this->literalString(),
            '<' => $this->hexString(),
            default => $this->numberOrKeyword(),
        };
    }

    private function dictionary(int $depth): array
    {
        $this->budget->spend(self::CONTAINER_COSTS);

        $values = [];

        while (!$this->accept('>>')) {
            $key = $this->value($depth + 1);

            if (!\is_string($key) || !str_starts_with($key, '/')) {
                throw new PdfException('Expected a name.');
            }

            $values[substr($key, 1)] = $this->value($depth + 1);
        }

        return $values;
    }

    private function list(int $depth): array
    {
        $this->budget->spend(self::CONTAINER_COSTS);

        ++$this->position;
        $values = [];

        while (!$this->accept(']')) {
            $values[] = $this->value($depth + 1);
        }

        return $values;
    }

    private function name(): string
    {
        $length = strcspn($this->data, self::DELIMITERS, $this->position + 1);
        $this->budget->spend($length);
        $name = substr($this->data, $this->position, $length + 1);
        $this->position += $length + 1;

        return (string) preg_replace_callback('/#([0-9a-f]{2})/i', static fn (array $match): string => \chr((int) hexdec($match[1])), $name);
    }

    private function literalString(): string
    {
        $string = '';
        $open = 0;
        $end = \strlen($this->data);

        for ($i = $this->position; $i < $end; ++$i) {
            $this->budget->spend(8);
            $char = $this->data[$i];

            if ('\\' === $char) {
                if (preg_match('/\G[0-7]{1,3}/', $this->data, $match, 0, $i + 1)) {
                    $string .= \chr((int) octdec($match[0]) & 255);
                    $i += \strlen($match[0]);

                    continue;
                }

                $next = $this->data[++$i] ?? '';

                if ("\r" === $next && "\n" === ($this->data[$i + 1] ?? '')) {
                    ++$i;
                }

                $string .= match ($next) {
                    'n' => "\n",
                    'r' => "\r",
                    't' => "\t",
                    'b' => "\x08",
                    'f' => "\f",
                    // A line break after a backslash is not part of the string
                    "\r", "\n" => '',
                    default => $next,
                };

                continue;
            }

            $open += match ($char) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };

            if (0 === $open) {
                $this->position = $i + 1;

                return $string;
            }

            $string .= $char;
        }

        throw new PdfException('Unexpected end of data.');
    }

    private function hexString(): string
    {
        $end = strpos($this->data, '>', $this->position) ?: throw new PdfException('Unexpected end of data.');
        $this->budget->spend($end - $this->position);
        $hex = (string) preg_replace('/[^0-9a-f]/i', '', substr($this->data, $this->position + 1, $end - $this->position - 1));
        $this->position = $end + 1;

        return '('.hex2bin(\strlen($hex) % 2 ? $hex.'0' : $hex);
    }

    private function numberOrKeyword(): PdfReference|bool|float|int|null
    {
        if (preg_match('/\G(\d+)[\0\t\n\f\r ]+\d+[\0\t\n\f\r ]+R(?![a-z])/i', $this->data, $match, 0, $this->position)) {
            $this->position += \strlen($match[0]);

            return new PdfReference((int) $match[1]);
        }

        $length = strcspn($this->data, self::DELIMITERS, $this->position);
        $this->budget->spend($length);
        $token = substr($this->data, $this->position, $length);
        $this->position += $length;

        return match (true) {
            'true' === $token => true,
            'false' === $token => false,
            'null' === $token => null,
            1 === preg_match('/^[+-]?\d+$/', $token) => (int) $token,
            is_numeric($token) => (float) $token,
            default => throw new PdfException('Unexpected token.'),
        };
    }

    private function skipWhitespace(): void
    {
        $start = $this->position;

        do {
            $this->position += strspn($this->data, self::WHITESPACE, $this->position);

            if ($comment = '%' === ($this->data[$this->position] ?? '')) {
                $this->position += strcspn($this->data, "\r\n", $this->position);
            }
        } while ($comment);

        $this->budget->spend($this->position - $start);
    }
}
