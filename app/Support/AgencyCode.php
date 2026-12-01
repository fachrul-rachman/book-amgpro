<?php

namespace App\Support;

final class AgencyCode
{
    public const PREFIX = 'AZHR';

    /** Digits the participant types after the fixed prefix: 1 to 10, leading zeros preserved. */
    public const SUFFIX_PATTERN = '/^[0-9]{1,10}$/';

    /** Canonical code from a validated numeric suffix, e.g. "00123" -> "AZHR00123". */
    public static function fromSuffix(string $suffix): string
    {
        return self::PREFIX.$suffix;
    }
}
