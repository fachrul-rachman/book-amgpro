<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/** Times are stored in UTC and shown in the business time zone (WIB). */
final class LocalTime
{
    /** The start of a local (WIB) calendar day, as a UTC instant. The day after it closes a half-open range. */
    public static function dayStart(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $date, config('event.timezone'))->startOfDay()->utc();
    }

    public static function display(?DateTimeInterface $time, string $format = 'd/m/Y H:i'): ?string
    {
        return $time === null
            ? null
            : CarbonImmutable::instance($time)->setTimezone(config('event.timezone'))->format($format);
    }
}
