<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

/**
 * Extracts everything the checks need from HTML that an editor has entered.
 */
final class HtmlParser
{
    private const MAX_FAKE_HEADING_LENGTH = 100;

    public function __construct(private readonly StyleInspector $styles = new StyleInspector())
    {
    }

    public function parse(string|null $html): ParsedHtml
    {
        $result = new ParsedHtml();
        $html = str_replace(['[nbsp]', '[-]', '[&]', '[lt]', '[gt]'], ['&nbsp;', '', '&amp;', '&lt;', '&gt;'], trim((string) $html));

        if ('' === $html) {
            return $result;
        }

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);

        try {
            $document->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $xpath = new \DOMXPath($document);

        $this->collectHeadings($xpath, $result);
        $this->collectLinks($xpath, $result);
        $this->collectImages($xpath, $result);
        $this->collectTables($xpath, $result);
        $this->collectFakeHeadings($xpath, $result);
        $this->collectFakeLists($xpath, $result);
        $this->styles->inspect($document, $result);

        return $result;
    }

    private function collectHeadings(\DOMXPath $xpath, ParsedHtml $result): void
    {
        foreach ($xpath->query('//h1|//h2|//h3|//h4|//h5|//h6') as $node) {
            $result->headings[] = new Heading((int) substr($node->nodeName, 1), $this->accessibleText($node));
        }
    }

    private function collectLinks(\DOMXPath $xpath, ParsedHtml $result): void
    {
        foreach ($xpath->query('//a[@href]') as $node) {
            \assert($node instanceof \DOMElement);

            if ('true' === $node->getAttribute('aria-hidden')) {
                continue;
            }

            $result->links[] = new Link(
                $this->linkName($node),
                trim($node->getAttribute('href')),
                $xpath->query('.//img', $node)->length > 0,
            );
        }
    }

    private function collectImages(\DOMXPath $xpath, ParsedHtml $result): void
    {
        $previousLink = null;
        $linkIsNamed = false;

        foreach ($xpath->query('//img') as $node) {
            \assert($node instanceof \DOMElement);

            $alt = Text::squish($node->getAttribute('alt')) ?: Text::squish($node->getAttribute('aria-label'));
            $link = $xpath->query('ancestor::a[@href][1]', $node)->item(0);

            // A link can contain many images
            if (!$link instanceof \DOMElement) {
                $linkIsNamed = false;
            } elseif (!$previousLink?->isSameNode($link)) {
                $linkIsNamed = '' !== $this->linkName($link);
            }

            $previousLink = $link;

            $result->images[] = new Image(
                trim($node->getAttribute('src')),
                $this->isEmptyInsertTag($alt) ? '' : $alt,
                $link && !$linkIsNamed,
                $linkIsNamed
                    || $this->isEmptyInsertTag($alt) && !$link
                    || 'true' === $node->getAttribute('aria-hidden')
                    || \in_array($node->getAttribute('role'), ['presentation', 'none'], true),
            );
        }
    }

    private function collectTables(\DOMXPath $xpath, ParsedHtml $result): void
    {
        foreach ($xpath->query('//table[not(@role="presentation") and not(@role="none")]') as $table) {
            if ($xpath->query('.//th', $table)->length > 0) {
                continue;
            }

            $rows = $xpath->query('.//tr', $table);
            $first = $rows->item(0);

            // A single row or column has no header to refer to
            if ($rows->length < 2 || !$first || $xpath->query('./td', $first)->length < 2) {
                continue;
            }

            $result->tablesWithoutHeader[] = Text::squish(implode(' | ', array_map(
                static fn (\DOMNode $cell): string => Text::squish($cell->textContent),
                iterator_to_array($xpath->query('./td', $first)),
            )));
        }
    }

    private function collectFakeHeadings(\DOMXPath $xpath, ParsedHtml $result): void
    {
        foreach ($xpath->query('//p[strong or b][not(ancestor::td) and not(ancestor::li)]') as $paragraph) {
            \assert($paragraph instanceof \DOMElement);

            if (!$paragraph->nextElementSibling) {
                continue;
            }

            $text = Text::squish($paragraph->textContent);
            $bold = '';

            foreach ($xpath->query('./strong|./b', $paragraph) as $node) {
                $bold .= $node->textContent;
            }

            if (
                '' === $text
                || Text::squish($bold) !== $text
                || mb_strlen($text) > self::MAX_FAKE_HEADING_LENGTH
                || preg_match('/[.!,;]$/u', $text)
            ) {
                continue;
            }

            $result->fakeHeadings[] = $text;
        }
    }

    private function collectFakeLists(\DOMXPath $xpath, ParsedHtml $result): void
    {
        $run = [];
        $previous = null;

        foreach ($xpath->query('//p') as $paragraph) {
            \assert($paragraph instanceof \DOMElement);

            // Only consecutive paragraphs can form a list
            if ($previous && !$paragraph->previousElementSibling?->isSameNode($previous)) {
                $this->flushList($run, $result);
            }

            foreach ($this->lines($paragraph) as $line) {
                if (preg_match('/^(?:[-–—•·*]|(\d{1,2})[.)])\s+\S/u', $line, $match)) {
                    $number = isset($match[1]) ? (int) $match[1] : null;
                    $last = $run ? end($run)['number'] : null;

                    // "1. Januar" followed by "24. Dezember" is not a list
                    if ($run && (($number === null) !== ($last === null) || null !== $number && $number !== $last + 1)) {
                        $this->flushList($run, $result);
                    }

                    $run[] = ['line' => $line, 'number' => $number];
                } else {
                    $this->flushList($run, $result);
                }
            }

            $previous = $paragraph;
        }

        $this->flushList($run, $result);
    }

    /**
     * @param list<array{line: string, number: int|null}> $run
     */
    private function flushList(array &$run, ParsedHtml $result): void
    {
        if (\count($run) > 1) {
            $result->fakeLists[] = $run[0]['line'];
        }

        $run = [];
    }

    /**
     * @return list<string>
     */
    private function lines(\DOMNode $paragraph): array
    {
        $text = '';

        $walk = static function (\DOMNode $node) use (&$walk, &$text): void {
            foreach ($node->childNodes as $child) {
                if ('br' === $child->nodeName) {
                    $text .= "\0";
                } elseif ($child instanceof \DOMText) {
                    $text .= $child->textContent;
                } else {
                    $walk($child);
                }
            }
        };

        $walk($paragraph);

        return array_values(array_filter(array_map(Text::squish(...), explode("\0", $text)), static fn (string $line): bool => '' !== $line));
    }

    private function linkName(\DOMElement $link): string
    {
        return Text::squish($link->getAttribute('aria-label'))
            ?: $this->accessibleText($link)
            ?: Text::squish($link->getAttribute('title'));
    }

    /**
     * Returns the text of a node including the alternative texts of its images.
     */
    private function accessibleText(\DOMNode $node): string
    {
        $text = '';

        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $text .= $child->textContent;
            } elseif ($child instanceof \DOMElement && 'true' !== $child->getAttribute('aria-hidden')) {
                $alt = $child->getAttribute('alt');

                $text .= match (true) {
                    'img' === $child->nodeName => $this->isEmptyInsertTag($alt) ? '' : ' '.$alt.' ',
                    '' !== $child->getAttribute('aria-label') => ' '.$child->getAttribute('aria-label').' ',
                    default => $this->accessibleText($child),
                };
            }
        }

        return Text::squish($text);
    }

    private function isEmptyInsertTag(string $value): bool
    {
        return str_starts_with($value, '{{empty');
    }
}
