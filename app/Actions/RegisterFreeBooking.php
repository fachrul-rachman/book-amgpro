<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Enums\DeliveryKind;
use App\Enums\TicketCode;
use App\Exceptions\RegistrationRejected;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\EligibleAgency;
use App\Models\TicketType;
use App\Services\Outbox;
use App\Services\TicketQr;
use App\Support\AgencyCode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Free registration: an eligible agency gets an approved ticket at once (no payment to review).
 * Name and level come from the eligibility record, read inside the transaction, so the form can
 * neither pick them nor use a record that was removed a moment ago.
 */
class RegisterFreeBooking
{
    public function __construct(private TicketQr $qr, private Outbox $outbox) {}

    /** @throws RegistrationRejected */
    public function handle(string $agencySuffix, string $memorialDirectorName, string $email, string $phone, bool $whatsappOptIn = false, string $agencyPrefix = AgencyCode::PREFIX): Booking
    {
        $agencyCode = AgencyCode::fromSuffix($agencySuffix, $agencyPrefix);

        return DB::transaction(function () use ($agencyCode, $memorialDirectorName, $email, $phone, $whatsappOptIn) {
            // No phase check: the free ticket has no schedule, being on the list is the only condition.
            $type = TicketType::query()->where('code', TicketCode::Free->value)->firstOrFail();

            $agency = EligibleAgency::query()->sharedLock()->find($agencyCode);
            if ($agency === null) {
                throw RegistrationRejected::notEligible();
            }

            $token = $this->qr->newToken();

            try {
                $booking = Booking::query()->create([
                    'agency_code' => $agencyCode,
                    'full_name' => $agency->full_name,
                    'memorial_director_name' => $memorialDirectorName,
                    'email' => Str::lower($email),
                    'whatsapp_phone' => $phone,
                    'whatsapp_opt_in' => $whatsappOptIn,
                    'level' => $agency->level,
                    'ticket_type_id' => $type->id,
                    'price_idr' => 0,
                    'status' => BookingStatus::Approved,
                    'approved_at' => now(),
                    'qr_token_hash' => $this->qr->hash($token),
                    'qr_token_ciphertext' => $this->qr->encrypt($token),
                ]);
            } catch (UniqueConstraintViolationException) {
                // The agency already has an active booking, or two requests raced: the database lets one through.
                throw RegistrationRejected::duplicate();
            }

            $this->outbox->queueTicket($booking, DeliveryKind::Approved, "booking:{$booking->id}:approved");
            AuditLog::record('booking.created', 'booking', $booking->id, ['phase' => TicketCode::Free->value]);
            AuditLog::record('booking.auto_approved', 'booking', $booking->id);

            return $booking;
        });
    }
}
