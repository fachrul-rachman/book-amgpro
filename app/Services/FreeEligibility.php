<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\EligibleAgency;
use App\Models\TicketType;
use App\Support\AgencyCode;

/**
 * The answer to "what may this code do?" for the public lookup. A listed agency may always register for free;
 * any other code goes to the paid form while a paid phase is open, and is turned away otherwise.
 * It reveals the name of a listed agency (an accepted trade-off, see 02-BUSINESS-RULES) and never the level.
 */
class FreeEligibility
{
    public const ELIGIBLE = 'eligible';

    public const TAKEN = 'taken';

    public const PAID = 'paid';

    public const CLOSED = 'closed';

    /** @return array{status: string, name: string|null} */
    public function check(string $agencySuffix, string $agencyPrefix = AgencyCode::PREFIX): array
    {
        $code = AgencyCode::fromSuffix($agencySuffix, $agencyPrefix);
        $agency = EligibleAgency::query()->find($code);

        return match (true) {
            $agency !== null && Booking::hasActiveFor($code) => ['status' => self::TAKEN, 'name' => null],
            $agency !== null => ['status' => self::ELIGIBLE, 'name' => $agency->full_name],
            TicketType::activeAt(now()) !== null => ['status' => self::PAID, 'name' => null],
            default => ['status' => self::CLOSED, 'name' => null],
        };
    }
}
