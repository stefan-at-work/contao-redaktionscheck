<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

/**
 * An opaque colour.
 */
final readonly class Color
{
    private const NAMES = [
        'aliceblue' => '#f0f8ff', 'antiquewhite' => '#faebd7', 'aqua' => '#00ffff', 'aquamarine' => '#7fffd4',
        'azure' => '#f0ffff', 'beige' => '#f5f5dc', 'bisque' => '#ffe4c4', 'black' => '#000000',
        'blanchedalmond' => '#ffebcd', 'blue' => '#0000ff', 'blueviolet' => '#8a2be2', 'brown' => '#a52a2a',
        'burlywood' => '#deb887', 'cadetblue' => '#5f9ea0', 'chartreuse' => '#7fff00', 'chocolate' => '#d2691e',
        'coral' => '#ff7f50', 'cornflowerblue' => '#6495ed', 'cornsilk' => '#fff8dc', 'crimson' => '#dc143c',
        'cyan' => '#00ffff', 'darkblue' => '#00008b', 'darkcyan' => '#008b8b', 'darkgoldenrod' => '#b8860b',
        'darkgray' => '#a9a9a9', 'darkgreen' => '#006400', 'darkgrey' => '#a9a9a9', 'darkkhaki' => '#bdb76b',
        'darkmagenta' => '#8b008b', 'darkolivegreen' => '#556b2f', 'darkorange' => '#ff8c00', 'darkorchid' => '#9932cc',
        'darkred' => '#8b0000', 'darksalmon' => '#e9967a', 'darkseagreen' => '#8fbc8f', 'darkslateblue' => '#483d8b',
        'darkslategray' => '#2f4f4f', 'darkslategrey' => '#2f4f4f', 'darkturquoise' => '#00ced1', 'darkviolet' => '#9400d3',
        'deeppink' => '#ff1493', 'deepskyblue' => '#00bfff', 'dimgray' => '#696969', 'dimgrey' => '#696969',
        'dodgerblue' => '#1e90ff', 'firebrick' => '#b22222', 'floralwhite' => '#fffaf0', 'forestgreen' => '#228b22',
        'fuchsia' => '#ff00ff', 'gainsboro' => '#dcdcdc', 'ghostwhite' => '#f8f8ff', 'gold' => '#ffd700',
        'goldenrod' => '#daa520', 'gray' => '#808080', 'green' => '#008000', 'greenyellow' => '#adff2f',
        'grey' => '#808080', 'honeydew' => '#f0fff0', 'hotpink' => '#ff69b4', 'indianred' => '#cd5c5c',
        'indigo' => '#4b0082', 'ivory' => '#fffff0', 'khaki' => '#f0e68c', 'lavender' => '#e6e6fa',
        'lavenderblush' => '#fff0f5', 'lawngreen' => '#7cfc00', 'lemonchiffon' => '#fffacd', 'lightblue' => '#add8e6',
        'lightcoral' => '#f08080', 'lightcyan' => '#e0ffff', 'lightgoldenrodyellow' => '#fafad2', 'lightgray' => '#d3d3d3',
        'lightgreen' => '#90ee90', 'lightgrey' => '#d3d3d3', 'lightpink' => '#ffb6c1', 'lightsalmon' => '#ffa07a',
        'lightseagreen' => '#20b2aa', 'lightskyblue' => '#87cefa', 'lightslategray' => '#778899',
        'lightslategrey' => '#778899', 'lightsteelblue' => '#b0c4de', 'lightyellow' => '#ffffe0', 'lime' => '#00ff00',
        'limegreen' => '#32cd32', 'linen' => '#faf0e6', 'magenta' => '#ff00ff', 'maroon' => '#800000',
        'mediumaquamarine' => '#66cdaa', 'mediumblue' => '#0000cd', 'mediumorchid' => '#ba55d3',
        'mediumpurple' => '#9370db', 'mediumseagreen' => '#3cb371', 'mediumslateblue' => '#7b68ee',
        'mediumspringgreen' => '#00fa9a', 'mediumturquoise' => '#48d1cc', 'mediumvioletred' => '#c71585',
        'midnightblue' => '#191970', 'mintcream' => '#f5fffa', 'mistyrose' => '#ffe4e1', 'moccasin' => '#ffe4b5',
        'navajowhite' => '#ffdead', 'navy' => '#000080', 'oldlace' => '#fdf5e6', 'olive' => '#808000',
        'olivedrab' => '#6b8e23', 'orange' => '#ffa500', 'orangered' => '#ff4500', 'orchid' => '#da70d6',
        'palegoldenrod' => '#eee8aa', 'palegreen' => '#98fb98', 'paleturquoise' => '#afeeee', 'palevioletred' => '#db7093',
        'papayawhip' => '#ffefd5', 'peachpuff' => '#ffdab9', 'peru' => '#cd853f', 'pink' => '#ffc0cb', 'plum' => '#dda0dd',
        'powderblue' => '#b0e0e6', 'purple' => '#800080', 'rebeccapurple' => '#663399', 'red' => '#ff0000',
        'rosybrown' => '#bc8f8f', 'royalblue' => '#4169e1', 'saddlebrown' => '#8b4513', 'salmon' => '#fa8072',
        'sandybrown' => '#f4a460', 'seagreen' => '#2e8b57', 'seashell' => '#fff5ee', 'sienna' => '#a0522d',
        'silver' => '#c0c0c0', 'skyblue' => '#87ceeb', 'slateblue' => '#6a5acd', 'slategray' => '#708090',
        'slategrey' => '#708090', 'snow' => '#fffafa', 'springgreen' => '#00ff7f', 'steelblue' => '#4682b4',
        'tan' => '#d2b48c', 'teal' => '#008080', 'thistle' => '#d8bfd8', 'tomato' => '#ff6347', 'turquoise' => '#40e0d0',
        'violet' => '#ee82ee', 'wheat' => '#f5deb3', 'white' => '#ffffff', 'whitesmoke' => '#f5f5f5', 'yellow' => '#ffff00',
        'yellowgreen' => '#9acd32',
    ];

    private function __construct(
        public int $red,
        public int $green,
        public int $blue,
    ) {
    }

    /**
     * Returns null for everything that has no fixed value, like "transparent",
     * "inherit", variables and transparent colours.
     */
    public static function parse(string $value): self|null
    {
        $value = strtolower(trim($value));
        $value = self::NAMES[$value] ?? $value;

        if (preg_match('/^#([0-9a-f]{3})f?$/', $value, $match)) {
            return new self(...array_map(static fn (string $digit): int => (int) hexdec($digit.$digit), str_split($match[1])));
        }

        if (preg_match('/^#([0-9a-f]{6})(?:ff)?$/', $value, $match)) {
            return new self(...array_map(static fn (string $digits): int => (int) hexdec($digits), str_split($match[1], 2)));
        }

        if (!preg_match('/^(rgb|hsl)a?\(([^()]*)\)$/', $value, $match)) {
            return null;
        }

        $parts = preg_split('~[\s,/]+~', trim($match[2]));

        if (!\in_array(\count($parts), [3, 4], true) || !\in_array($parts[3] ?? '1', ['1', '1.0', '100%'], true)) {
            return null;
        }

        foreach ($parts as $part) {
            if (!preg_match('/^[+-]?(?:\d+\.?\d*|\.\d+)(?:%|deg)?$/', $part)) {
                return null;
            }
        }

        if ('hsl' === $match[1]) {
            return self::fromHsl((float) $parts[0], (float) $parts[1] / 100, (float) $parts[2] / 100);
        }

        return new self(...array_map(
            static fn (string $part): int => (int) round(max(0, min(255, str_ends_with($part, '%') ? (float) $part / 100 * 255 : (float) $part))),
            \array_slice($parts, 0, 3),
        ));
    }

    /**
     * Returns the contrast ratio as defined by WCAG, a value from 1 to 21.
     */
    public function contrast(self $other): float
    {
        $luminances = [$this->luminance(), $other->luminance()];

        return (max($luminances) + 0.05) / (min($luminances) + 0.05);
    }

    public function __toString(): string
    {
        return \sprintf('#%02x%02x%02x', $this->red, $this->green, $this->blue);
    }

    private function luminance(): float
    {
        $channel = static function (int $value): float {
            $value /= 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $channel($this->red) + 0.7152 * $channel($this->green) + 0.0722 * $channel($this->blue);
    }

    private static function fromHsl(float $hue, float $saturation, float $lightness): self
    {
        $saturation = max(0, min(1, $saturation));
        $lightness = max(0, min(1, $lightness));

        $channel = static function (int $offset) use ($hue, $saturation, $lightness): int {
            $position = fmod($offset + $hue / 30, 12);
            $position += $position < 0 ? 12 : 0;

            return (int) round(255 * ($lightness - $saturation * min($lightness, 1 - $lightness) * max(-1, min($position - 3, 9 - $position, 1))));
        };

        return new self($channel(0), $channel(8), $channel(4));
    }
}
