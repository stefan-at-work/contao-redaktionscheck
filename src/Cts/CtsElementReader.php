<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Cts;

use Contao\StringUtil;
use StefanAtWork\RedaktionscheckBundle\Element\ElementContent;
use StefanAtWork\RedaktionscheckBundle\Element\ElementReaderInterface;

/**
 * Reads the values the element generator stores in tl_content.ctselements.
 */
final class CtsElementReader implements ElementReaderInterface
{
    private const ALT_TEXT = '/alt(?:ernativ(?:er)?)?_?text/i';
    private const LINK_TEXT = '/(?:link|button|btn)_?text/i';

    /** Backgrounds, overlays and map markers need no alternative text */
    private const DECORATIVE = '/bg|background|overlay|marker/i';

    public function __construct(private readonly CtsDefinitions $definitions)
    {
    }

    public function getColumns(): array
    {
        return ['ctselements'];
    }

    public function supports(string $type): bool
    {
        return null !== $this->definitions->get($type);
    }

    /**
     * Tells whether editors can only add the alternative text to the file, because the
     * element has no field for it.
     */
    public function needsFileMetadata(string $type): bool
    {
        $definition = $this->definitions->get($type);

        return null !== $definition && !array_filter(
            $definition['fields'],
            static fn (array $field): bool => 'text' === $field['type'] && !$field['url'] && preg_match(self::ALT_TEXT, $field['name']),
        );
    }

    public function read(array $row, ElementContent $content): void
    {
        $definition = $this->definitions->get((string) $row['type']);
        $values = StringUtil::deserialize($row['ctselements'] ?? null, true);

        if (!$definition || !$values) {
            return;
        }

        $fields = $definition['fields'];
        $texts = array_filter($fields, static fn (array $field): bool => 'text' === $field['type'] && !$field['url']);
        // The header image can be a background, then the template uses it in the stylesheet only
        $images = 'bgimg' === ($values['ctsimgasbg'] ?? null) ? [] : array_filter($fields, $this->isImage(...));
        $links = array_filter($fields, $this->isLink(...));
        $altTexts = $this->pair($images, $texts, self::ALT_TEXT);
        $linkTexts = $this->pair($links, $texts, self::LINK_TEXT);

        foreach ($fields as $name => $field) {
            $value = $values[$name] ?? null;

            if (null === $value) {
                continue;
            }

            if (isset($images[$name])) {
                $content->addImages((array) $value, $this->text($values, $altTexts[$name] ?? null));
            } elseif ('fileTree' === $field['type']) {
                // Only documents are read from it, backgrounds stay out
                $content->addDownloads((array) $value);
            } elseif (isset($links[$name])) {
                // Without a text the template may link the whole element
                if ('' !== ($url = $this->text($values, $name)) && '' !== ($text = $this->text($values, $linkTexts[$name] ?? null))) {
                    $content->addLink($url, $text);
                }
            } elseif ('inputUnit' === $field['type']) {
                // The type is also used for sizes, for example with the unit "px"
                if (\is_array($value) && preg_match('/^h([1-6])$/', (string) ($value['unit'] ?? ''), $matches)) {
                    $content->addHeading((int) $matches[1], $this->decode($value['value'] ?? null));
                }
            } elseif ($field['html'] || 'listWizard' === $field['type']) {
                foreach ((array) $value as $html) {
                    $content->addHtml($this->decode($html));
                }
            }
        }

        $content->setLabel($this->label($definition, $values));
    }

    /**
     * @param array{group: int, name: string, type: string, html: bool, url: bool, extensions: string} $field
     */
    private function isImage(array $field): bool
    {
        // A field that also accepts documents is a download
        return 'fileTree' === $field['type']
            && !preg_match(self::DECORATIVE, $field['name'])
            && !str_contains(strtolower($field['extensions']), 'pdf');
    }

    /**
     * @param array{group: int, name: string, type: string, html: bool, url: bool, extensions: string} $field
     */
    private function isLink(array $field): bool
    {
        // The target of an image has no text of its own
        return 'text' === $field['type'] && $field['url'] && !preg_match('/image|img/i', $field['name']);
    }

    /**
     * Finds the text that belongs to an image or a link, e.g. "ctshyperlink2" and
     * "ctstlinktext2". Fields of the same group come first.
     *
     * @param array<string, array<string, mixed>> $targets
     * @param array<string, array<string, mixed>> $texts
     *
     * @return array<string, string>
     */
    private function pair(array $targets, array $texts, string $pattern): array
    {
        $texts = array_filter($texts, static fn (array $text): bool => (bool) preg_match($pattern, $text['name']));
        $pairs = [];

        foreach ($targets as $name => $target) {
            $sameGroup = static fn (array $field): bool => $field['group'] === $target['group'];
            $candidates = array_filter($texts, $sameGroup) ?: $texts;
            $rivals = $candidates === $texts ? $targets : array_filter($targets, $sameGroup);

            if (1 === \count($candidates) && 1 === \count($rivals)) {
                $pairs[$name] = array_key_first($candidates);

                continue;
            }

            foreach ($candidates as $candidate => $text) {
                if ($this->suffix($name) === $this->suffix($candidate)) {
                    $pairs[$name] = $candidate;

                    break;
                }
            }
        }

        return $pairs;
    }

    private function suffix(string $name): string
    {
        return (string) preg_replace('/^cts|alternativ(?:er)?|alt|image|img|hyper|t?link|button|btn|text|url|_/i', '', $name);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function text(array $values, string|null $name): string
    {
        return null === $name ? '' : trim($this->decode($values[$name] ?? null));
    }

    private function decode(mixed $value): string
    {
        // The element generator does the same before the output
        return \is_string($value) ? StringUtil::restoreBasicEntities(html_entity_decode($value)) : '';
    }

    /**
     * @param array{fields: array<string, array<string, mixed>>, labels: list<string>} $definition
     * @param array<string, mixed>                                                     $values
     */
    private function label(array $definition, array $values): string
    {
        $names = array_keys(array_filter($definition['fields'], static fn (array $field): bool => \in_array($field['type'], ['inputUnit', 'textarea'], true)));

        foreach ([...$definition['labels'], ...$names] as $name) {
            $value = $values[$name] ?? null;

            // Skip sizes
            if (\is_array($value) && !preg_match('/^(?:h[1-6]|div|p|span)$/', (string) ($value['unit'] ?? ''))) {
                continue;
            }

            if ('' !== $text = trim(strip_tags($this->decode(\is_array($value) ? $value['value'] ?? null : $value)))) {
                return $text;
            }
        }

        return '';
    }
}
