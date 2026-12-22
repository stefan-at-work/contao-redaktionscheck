<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Design;

use StefanAtWork\RedaktionscheckBundle\Content\Color;
use StefanAtWork\RedaktionscheckBundle\Content\Text;

/**
 * The result of a measurement. It comes from the browser, so nothing in it is trusted.
 */
final readonly class Measurement
{
    public const DEVICES = ['desktop', 'mobile'];

    /** A problem of more articles is a problem of the theme */
    private const MAX_ARTICLES = 3;
    private const MAX_FINDINGS = 500;
    private const MAX_PAGES = 200;

    /**
     * @param int                          $pages    Number of measured pages
     * @param int                          $total    Number of public pages
     * @param int                          $unclear  Texts on images or gradients
     * @param list<string>                 $failed   Titles of the pages that could not be measured
     * @param list<array<string, mixed>>   $findings
     */
    private function __construct(
        public int $pages,
        public int $total,
        public int $unclear,
        public array $failed,
        public array $findings,
    ) {
    }

    /**
     * @throws \InvalidArgumentException
     */
    public static function fromJson(string $json): self
    {
        $data = json_decode($json, true, 16);

        if (!\is_array($data) || !\is_array($data['findings'] ?? null)) {
            throw new \InvalidArgumentException('Invalid measurement.');
        }

        $findings = array_values(array_filter(array_map(self::createFinding(...), \array_slice($data['findings'], 0, self::MAX_FINDINGS))));

        // The problems that affect the most pages first
        usort($findings, static fn (array $a, array $b): int => [\count($b['pages']), $a['type'], $a['selector']] <=> [\count($a['pages']), $b['type'], $b['selector']]);

        return new self(
            self::integer($data['pages'] ?? 0),
            self::integer($data['total'] ?? 0),
            self::integer($data['unclear'] ?? 0),
            array_map(static fn (mixed $title): string => self::text($title, 255), \array_slice(array_values((array) ($data['failed'] ?? [])), 0, self::MAX_PAGES)),
            $findings,
        );
    }

    public function toJson(): string
    {
        return json_encode(get_object_vars($this), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public function count(string $type): int
    {
        return \count(array_filter($this->findings, static fn (array $finding): bool => $type === $finding['type']));
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function createFinding(mixed $data): array|null
    {
        if (!\is_array($data)) {
            return null;
        }

        $finding = [
            'type' => $data['type'] ?? null,
            'text' => self::text($data['text'] ?? '', 120),
            'selector' => self::text($data['selector'] ?? '', 200),
            'devices' => array_values(array_intersect(self::DEVICES, array_filter((array) ($data['devices'] ?? []), is_string(...)))),
            'articles' => self::createArticles($data['articles'] ?? null),
            'pages' => self::createPages($data['pages'] ?? null),
        ];

        if (!$finding['pages']) {
            return null;
        }

        if ('size' === $finding['type']) {
            return [...$finding, 'size' => round((float) self::number($data['size'] ?? 0), 1)];
        }

        $color = Color::parse(self::text($data['color'] ?? '', 50));
        $background = Color::parse(self::text($data['background'] ?? '', 50));

        if ('contrast' !== $finding['type'] || !$color || !$background) {
            return null;
        }

        return [
            ...$finding,
            'color' => (string) $color,
            'background' => (string) $background,
            // Round down, because 4.49 is not enough
            'ratio' => floor($color->contrast($background) * 100) / 100,
            'required' => 3.0 === (float) self::number($data['required'] ?? 0) ? 3.0 : 4.5,
        ];
    }

    /**
     * @return list<int> The articles to edit, empty if the problem is also somewhere else
     */
    private static function createArticles(mixed $articles): array
    {
        if (!\is_array($articles) || \count($articles) > self::MAX_ARTICLES) {
            return [];
        }

        $ids = array_map(self::integer(...), array_values($articles));

        return \in_array(0, $ids, true) ? [] : $ids;
    }

    /**
     * @return list<array{title: string, url: string}>
     */
    private static function createPages(mixed $pages): array
    {
        $result = [];

        foreach (\is_array($pages) ? \array_slice($pages, 0, self::MAX_PAGES) : [] as $page) {
            $url = \is_array($page) && \is_string($page['url'] ?? null) ? $page['url'] : '';

            // Only paths of this website
            if (preg_match('~^/(?![/\\\\])[^\s\\\\]*$~D', $url)) {
                $result[] = ['title' => self::text($page['title'] ?? '', 255), 'url' => mb_substr($url, 0, 2000)];
            }
        }

        return $result;
    }

    private static function text(mixed $value, int $length): string
    {
        return \is_string($value) ? Text::excerpt(Text::squish(mb_scrub($value)), $length) : '';
    }

    private static function number(mixed $value): float|int
    {
        return \is_int($value) || \is_float($value) ? $value : 0;
    }

    private static function integer(mixed $value): int
    {
        return max(0, (int) self::number($value));
    }
}
