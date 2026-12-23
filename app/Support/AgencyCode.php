<?php

namespace App\Support;

final class AgencyCode
{
    public const PREFIX = 'AZHR';

    public const PREFIXES = [self::PREFIX, 'BASIC'];

    public const SUFFIX_PATTERN = '/\A[0-9]{1,10}\z/';

    public const ROUTE_PATTERN = '(?:AZHR|BASIC)[0-9]{1,10}';

    /** @return array<string, list<string>> */
    public static function inputRules(): array
    {
        return [
            'agency_prefix' => ['sometimes', 'required', 'string', 'in:'.implode(',', self::PREFIXES)],
            'agency_suffix' => ['required', 'string', 'regex:'.self::SUFFIX_PATTERN],
        ];
    }

    /** Older clients omit the prefix and continue to use AZHR. */
    public static function fromSuffix(string $suffix, string $prefix = self::PREFIX): string
    {
        return $prefix.$suffix;
    }

    /** Safely identify form submissions, including before request validation runs. */
    public static function fromFormInput(mixed $suffix, mixed $prefix = self::PREFIX): ?string
    {
        if (! is_string($suffix) || ! in_array($prefix, self::PREFIXES, true)
            || preg_match(self::SUFFIX_PATTERN, $suffix) !== 1) {
            return null;
        }

        return self::fromSuffix($suffix, (string) $prefix);
    }

    /** Full codes are case-insensitive on import; digit-only values still mean AZHR. */
    public static function fromSpreadsheet(string $value): ?string
    {
        if (preg_match('/\A(AZHR|BASIC)?([0-9]{1,10})\z/i', trim($value), $matches) !== 1) {
            return null;
        }

        return self::fromSuffix($matches[2], strtoupper($matches[1] ?: self::PREFIX));
    }
}
