<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Enums\DeliveryKind;
use App\Exceptions\BookingActionRejected;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Services\Outbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Sends the existing ticket again, to the email address on record now. Never issues a new QR, never changes status. */
class ResendTicket
{
    public function __construct(private Outbox $outbox) {}

    public function handle(Booking $booking): void
    {
        DB::transaction(function () use ($booking) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if (! in_array($locked->status, [BookingStatus::Approved, BookingStatus::CheckedIn], true)) {
                throw BookingActionRejected::notResendable();
            }

            // Each explicit resend is its own delivery, so it gets its own key.
            $this->outbox->queue($locked->id, DeliveryKind::Resend, $locked->email, "booking:{$locked->id}:resend:".Str::ulid());
            AuditLog::record('booking.ticket_resent', 'booking', $locked->id);
        });
    }
}
