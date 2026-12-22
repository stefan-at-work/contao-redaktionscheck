<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

final class Text
{
    /**
     * Converts a plain text field to readable text. Contao 5 stores such fields with
     * encoded entities, Contao 6 stores them as entered.
     */
    public static function plain(string|null $value): string
    {
        $value = str_replace(['[nbsp]', '[-]', '[&]', '[lt]', '[gt]'], [' ', '', '&', '<', '>'], (string) $value);
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return self::squish($value);
    }

    public static function squish(string $value): string
    {
        // Remove soft hyphens and zero-width characters, they are not perceivable
        $value = preg_replace('/[\x{00AD}\x{200B}-\x{200D}\x{FEFF}]/u', '', $value) ?? $value;

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $value) ?? $value);
    }

    public static function excerpt(string $value, int $length = 120): string
    {
        return mb_strlen($value) > $length ? rtrim(mb_substr($value, 0, $length - 1)).'…' : $value;
    }
}
