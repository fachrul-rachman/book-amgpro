<?php

namespace App\Services;

use App\Enums\TicketCode;
use App\Models\Booking;
use App\Models\EligibleAgency;
use App\Models\TicketType;
use App\Support\AgencyCode;

/**
 * The answer to "may this code register for free right now?" for the public lookup.
 * It reveals the name (an accepted trade-off, see 02-BUSINESS-RULES) and never the level.
 */
class FreeEligibility
{
    public const CLOSED = 'closed';

    public const NOT_FOUND = 'not_found';

    public const TAKEN = 'taken';

    public const ELIGIBLE = 'eligible';

    /** @return array{status: string, name: string|null} */
    public function check(string $agencySuffix): array
    {
        if (TicketType::activeAt(now())?->code !== TicketCode::Free) {
            return ['status' => self::CLOSED, 'name' => null];
        }

        $code = AgencyCode::fromSuffix($agencySuffix);
        $agency = EligibleAgency::query()->find($code);

        return match (true) {
            $agency === null => ['status' => self::NOT_FOUND, 'name' => null],
            Booking::hasActiveFor($code) => ['status' => self::TAKEN, 'name' => null],
            default => ['status' => self::ELIGIBLE, 'name' => $agency->full_name],
        };
    }
}
