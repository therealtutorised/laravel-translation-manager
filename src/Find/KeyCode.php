<?php

namespace HighSolutions\TranslationManager\Find;

/**
 * The hidden code that names a text's key in find mode: a mark and five
 * digits, written in supplementary variation selectors (U+E0100..U+E01EF).
 * Browsers draw those as nothing, and unlike zero-width joiners they don't
 * change how Arabic or Urdu letters join. The digits come from a hash of the
 * full key, so making a code needs no lookup.
 */
class KeyCode
{

    const FIRST = 0xE0100;
    const MARK = 0xE01EF;
    const RADIX = 239;
    const DIGITS = 5;
    const PATTERN = '/[\x{E0100}-\x{E01EF}]+/u';

    /**
     * The number a full key ("file.key") is known by.
     */
    public static function number(string $fullKey): int
    {
        return hexdec(substr(md5($fullKey), 0, 10)) % (self::RADIX ** self::DIGITS);
    }

    public static function of(string $fullKey): string
    {
        $number = self::number($fullKey);
        $digits = '';

        for ($i = 0; $i < self::DIGITS; $i++) {
            $digits = mb_chr(self::FIRST + $number % self::RADIX) . $digits;
            $number = intdiv($number, self::RADIX);
        }

        return mb_chr(self::MARK) . $digits;
    }

    /**
     * The text with its key's code at the end. A text with "|" gets the code
     * on every part, so whichever plural form is picked carries one.
     */
    public static function add(string $text, string $fullKey): string
    {
        $code = self::of($fullKey);

        return implode('|', array_map(fn ($part) => $part . $code, explode('|', $text)));
    }

    public static function strip(string $text): string
    {
        return preg_replace(self::PATTERN, '', $text) ?? $text;
    }

}
