<?php

namespace App\Support;

final class Phone
{
    public const CANONICAL_PATTERN = '/\A628[0-9]{8,11}\z/';

    /** Check form input before stripping separators, so arbitrary text is never accepted as a number. */
    public static function normalizeMobileInput(mixed $input): ?string
    {
        if (! is_string($input) || strlen($input) > 40 || preg_match('/\A(?:\+62|[0-9])[0-9 ().-]*\z/', $input) !== 1) {
            return null;
        }

        return self::normalize($input);
    }

    /**
     * Canonical Indonesian mobile number: digits only, international form
     * without "+" (e.g. 081234567890, +62 812-3456-7890 -> 6281234567890).
     * Returns null when the input is not a plausible mobile number.
     */
    public static function normalize(?string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $input);

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return preg_match(self::CANONICAL_PATTERN, $digits) === 1 ? $digits : null;
    }

    /** Local form shown to people: 6281234567890 -> 081234567890. */
    public static function display(string $canonical): string
    {
        return str_starts_with($canonical, '62') ? '0'.substr($canonical, 2) : $canonical;
    }
}
