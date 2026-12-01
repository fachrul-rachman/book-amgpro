<?php

namespace App\Support;

final class Phone
{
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

        return preg_match('/^628\d{8,11}$/', $digits) === 1 ? $digits : null;
    }

    /** Local form shown to people: 6281234567890 -> 081234567890. */
    public static function display(string $canonical): string
    {
        return str_starts_with($canonical, '62') ? '0'.substr($canonical, 2) : $canonical;
    }
}
