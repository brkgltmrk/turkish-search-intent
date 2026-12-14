<?php

declare(strict_types=1);

namespace Brkgltmrk\TurkishSearchIntent;

/**
 * Turkish-aware text folding, shared by the parser and the dictionaries.
 * Kept in sync with fold() in js/src/core.js.
 */
final class TextFolder
{
    private const FOLD_MAP = [
        'İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Î' => 'i', 'î' => 'i',
        'Ş' => 's', 'ş' => 's',
        'Ğ' => 'g', 'ğ' => 'g',
        'Ü' => 'u', 'ü' => 'u', 'Û' => 'u', 'û' => 'u',
        'Ö' => 'o', 'ö' => 'o',
        'Ç' => 'c', 'ç' => 'c',
        'Â' => 'a', 'â' => 'a',
        "\u{0307}" => '',
    ];

    /**
     * "Netflix'teki EN İYİ Bilim-Kurgu 🎬" → "netflix en iyi bilim kurgu".
     *
     * A suffix written after an apostrophe (Netflix'te, Prime Video’da) is
     * dropped, Turkish letters are folded to ASCII, everything that is not a
     * letter or digit becomes a single space.
     */
    public static function fold(string $text): string
    {
        if ($text === '') {
            return '';
        }

        $text = mb_scrub($text, 'UTF-8');
        $text = preg_replace("/['’‘`´]\\p{L}*/u", '', $text) ?? '';
        $text = strtr($text, self::FOLD_MAP);
        $text = mb_strtolower($text, 'UTF-8');

        if (class_exists(\Normalizer::class)) {
            $decomposed = \Normalizer::normalize($text, \Normalizer::FORM_D);
            if (is_string($decomposed)) {
                $text = preg_replace('/\p{M}+/u', '', $decomposed) ?? $text;
            }
        }

        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? '';

        return trim($text);
    }

    /**
     * @return list<string>
     */
    public static function words(string $text): array
    {
        $folded = self::fold($text);

        return $folded === '' ? [] : explode(' ', $folded);
    }
}
