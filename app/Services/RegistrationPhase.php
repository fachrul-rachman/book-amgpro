<?php

namespace App\Services;

use App\Enums\TicketCode;
use App\Exceptions\RegistrationRejected;
use App\Models\TicketType;

/** Which phase is open right now, judged by the server clock only. */
class RegistrationPhase
{
    /**
     * The open phase, provided it is the one the participant saw on the page.
     *
     * @throws RegistrationRejected
     */
    public function open(TicketCode $seenPhase): TicketType
    {
        $type = TicketType::activeAt(now());

        if ($type === null) {
            throw RegistrationRejected::closed();
        }

        if ($type->code !== $seenPhase) {
            throw RegistrationRejected::phaseChanged();
        }

        return $type;
    }
}
