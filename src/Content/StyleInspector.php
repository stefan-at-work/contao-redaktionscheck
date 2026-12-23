<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

/**
 * Checks colours and font sizes that an editor has set in the text. What comes from the
 * style sheets of the website is not known here.
 */
final class StyleInspector
{
    private const DEFAULT_SIZE = 16.0;
    private const UNITS = ['px' => 1.0, 'pt' => 4 / 3, 'pc' => 16.0, 'cm' => 96 / 2.54, 'mm' => 96 / 25.4, 'in' => 96.0, 'rem' => self::DEFAULT_SIZE];
    private const KEYWORDS = ['xx-small' => 9.0, 'x-small' => 10.0, 'small' => 13.0, 'medium' => 16.0, 'large' => 18.0, 'x-large' => 24.0, 'xx-large' => 32.0, 'xxx-large' => 48.0];
    private const FONT_TAG_SIZES = [1 => 10.0, 2 => 13.0, 3 => 16.0, 4 => 18.0, 5 => 24.0, 6 => 32.0, 7 => 48.0];

    /** Text that is almost invisible on the assumed background surely has another one */
    private const MIN_ASSUMED_CONTRAST = 1.25;

    private readonly Color $background;

    /** Numbers the elements to tell their formatting apart */
    private int $elements = 0;

    public function __construct(
        string $backgroundColor = '#ffffff',
        private readonly int $minFontSize = 12,
    ) {
        $this->background = Color::parse($backgroundColor) ?? throw new \InvalidArgumentException(\sprintf('Invalid background color "%s".', $backgroundColor));
    }

    public function inspect(\DOMNode $root, ParsedHtml $result): void
    {
        $this->elements = 0;
        $findings = ['lowContrast' => [], 'smallText' => []];

        $this->walk($root, [
            'color' => null,
            'colorSource' => null,
            'background' => null,
            // False if there is an image or a transparent colour behind the text
            'backgroundKnown' => true,
            'size' => self::DEFAULT_SIZE,
            'sizeSource' => null,
            'bold' => false,
            'mainHeading' => false,
        ], $findings);

        foreach ($findings as $property => $texts) {
            foreach ($texts as ['text' => $text, 'details' => $details]) {
                $result->$property[] = Text::excerpt(Text::squish($text), 80).' ('.$details.')';
            }
        }
    }

    /**
     * @param array<string, mixed>                                              $style
     * @param array<string, array<string, array{text: string, details: string}>> $findings
     */
    private function walk(\DOMNode $node, array $style, array &$findings): void
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                if ('' !== Text::squish($child->textContent)) {
                    $this->checkText($child->textContent, $style, $findings);
                }
            } elseif ($child instanceof \DOMElement && !\in_array($child->nodeName, ['script', 'style', 'template'], true)) {
                $childStyle = $this->applyElement($child, $style);

                if (null !== $childStyle) {
                    $this->walk($child, $childStyle, $findings);
                }
            }
        }
    }

    private function checkText(string $text, array $style, array &$findings): void
    {
        if ($style['color'] && $style['backgroundKnown']) {
            $background = $style['background'] ?? $this->background;
            $contrast = $style['color']->contrast($background);
            $isLarge = $style['mainHeading'] || $style['size'] >= 24 || $style['bold'] && $style['size'] >= 18.66;

            if ($contrast < ($isLarge ? 3 : 4.5) && ($style['background'] || $contrast >= self::MIN_ASSUMED_CONTRAST)) {
                // Round down, because 4.49 is not enough
                $ratio = number_format(floor($contrast * 100) / 100, 2, '.', '');
                $colors = $style['background'] ? $style['color'].' / '.$background : (string) $style['color'];
                $this->addFinding($findings['lowContrast'], $style['colorSource'], $text, $colors.', '.$ratio.':1');
            }
        }

        if ($style['sizeSource'] && round($style['size'], 2) < $this->minFontSize) {
            $this->addFinding($findings['smallText'], $style['sizeSource'], $text, $style['sizeLabel']);
        }
    }

    /**
     * Texts with the same formatting are one finding.
     *
     * @param array<string, array{text: string, details: string}> $findings
     */
    private function addFinding(array &$findings, string $source, string $text, string $details): void
    {
        $key = $source.$details;
        $findings[$key] ??= ['text' => '', 'details' => $details];
        $findings[$key]['text'] .= $text.' ';
    }

    /**
     * @return array<string, mixed>|null Null if the element is not visible
     */
    private function applyElement(\DOMElement $element, array $style): array|null
    {
        $css = $this->declarations($element->getAttribute('style'));

        if ('none' === ($css['display'] ?? '') || 'hidden' === ($css['visibility'] ?? '')) {
            return null;
        }

        $source = ++$this->elements.'|';

        if (\in_array($element->nodeName, ['h1', 'h2'], true)) {
            $style['mainHeading'] = true;
        }

        // The style sheet sets the colour of links
        if ('a' === $element->nodeName) {
            $style['color'] = null;
        }

        if (\in_array($element->nodeName, ['strong', 'b', 'th', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
            $style['bold'] = true;
        }

        if (isset($css['font-weight'])) {
            $style['bold'] = \in_array($css['font-weight'], ['bold', 'bolder'], true) || (int) $css['font-weight'] >= 700;
        }

        $this->applyColor($css['color'] ?? ('font' === $element->nodeName ? $element->getAttribute('color') : ''), $source, $style);
        $this->applyBackground($css, $element->getAttribute('bgcolor'), $source, $style);
        $this->applySize($css, $element, $source, $style);

        return $style;
    }

    private function applyColor(string $value, string $source, array &$style): void
    {
        if ('' === $value || \in_array($value, ['inherit', 'currentcolor'], true)) {
            return;
        }

        // Unknown values like variables are not checked
        $style['color'] = Color::parse($value);
        $style['colorSource'] = $source;
    }

    private function applyBackground(array $css, string $attribute, string $source, array &$style): void
    {
        $value = trim(($css['background'] ?? '').' '.($css['background-color'] ?? '')) ?: strtolower(trim($attribute));

        if (preg_match('/url\(|gradient\(|var\(/', $value.($css['background-image'] ?? ''))) {
            $style['background'] = null;
            $style['backgroundKnown'] = false;

            return;
        }

        preg_match_all('/(?:rgb|hsl)a?\([^()]*\)|[^\s]+/', $value, $matches);

        foreach ($matches[0] as $token) {
            if ($color = Color::parse($token)) {
                $style['background'] = $color;
                $style['backgroundKnown'] = true;
                // The background makes the text of this element unreadable
                $style['colorSource'] = $source;
            } elseif (preg_match('/^(?:#|rgb|hsl)/', $token)) {
                $style['background'] = null;
                $style['backgroundKnown'] = false;
            }
        }
    }

    private function applySize(array $css, \DOMElement $element, string $source, array &$style): void
    {
        $value = $css['font-size'] ?? '';

        if ('' === $value && preg_match('~(?:^|\s)([\d.]+(?:px|pt|pc|cm|mm|in|r?em|%)|(?:xx?-)?(?:small|large)|medium)(?:\s*/|\s)~', $css['font'] ?? '', $match)) {
            $value = $match[1];
        }

        $size = match (true) {
            '' === $value && 'font' === $element->nodeName => self::FONT_TAG_SIZES[(int) $element->getAttribute('size')] ?? null,
            isset(self::KEYWORDS[$value]) => self::KEYWORDS[$value],
            'smaller' === $value => $style['size'] / 1.2,
            'larger' === $value => $style['size'] * 1.2,
            1 === preg_match('/^(\d*\.?\d+)(px|pt|pc|cm|mm|in|rem|em|%)$/', $value, $match) => (float) $match[1] * match ($match[2]) {
                'em' => $style['size'],
                '%' => $style['size'] / 100,
                default => self::UNITS[$match[2]],
            },
            default => null,
        };

        // Hidden texts often have the size 0, superscripts are always smaller
        if (null === $size || $size <= 0 || \in_array($element->nodeName, ['sup', 'sub'], true)) {
            return;
        }

        $style['size'] = $size;
        $style['sizeSource'] = $source;
        $style['sizeLabel'] = $value ?: 'size='.$element->getAttribute('size');
    }

    /**
     * @return array<string, string>
     */
    private function declarations(string $css): array
    {
        $declarations = [];

        // Do not split addresses like "url(data:image/png;base64,…)"
        preg_match_all('/(?:[^;(]++|\([^)]*+\)?+)++/', $css, $matches);

        foreach ($matches[0] ?? [] as $declaration) {
            if (2 === \count($parts = explode(':', $declaration, 2))) {
                $declarations[strtolower(trim($parts[0]))] = strtolower(trim(str_ireplace('!important', '', $parts[1])));
            }
        }

        return $declarations;
    }
}
