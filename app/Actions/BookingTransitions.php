<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Enums\DeliveryKind;
use App\Exceptions\BookingActionRejected;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\User;
use App\Services\Outbox;
use App\Services\TicketQr;
use Illuminate\Support\Facades\DB;

/**
 * The only way a Main Admin moves a booking between states (02-BUSINESS-RULES).
 * Every move is one conditional UPDATE ("only if still in the expected state") in one transaction with
 * its audit entry and its email intent, so a double click or two admins can never apply it twice.
 */
class BookingTransitions
{
    public function __construct(private Outbox $outbox, private TicketQr $qr) {}

    /** Pending -> Approved: issue the QR and queue the ticket email. */
    public function approve(Booking $booking, User $admin): void
    {
        $token = $this->qr->newToken();

        $this->transition($booking, BookingStatus::Pending, [
            'status' => BookingStatus::Approved->value,
            'approved_at' => now(),
            'approved_by' => $admin->id,
            'qr_token_hash' => $this->qr->hash($token),
            'qr_token_ciphertext' => $this->qr->encrypt($token),
        ], DeliveryKind::Approved, 'booking.approved');
    }

    /** Pending -> Rejected: the agency code is released (the unique index only covers active statuses). */
    public function reject(Booking $booking, User $admin, string $reason): void
    {
        $this->transition($booking, BookingStatus::Pending, [
            'status' => BookingStatus::Rejected->value,
            'rejected_at' => now(),
            'rejected_by' => $admin->id,
            'rejection_reason' => $reason,
        ], DeliveryKind::Rejected, 'booking.rejected', ['reason' => $reason]);
    }

    /** Approved -> Cancelled: the QR stops working because only Approved tickets can be checked in. */
    public function cancel(Booking $booking, User $admin, string $reason): void
    {
        $this->transition($booking, BookingStatus::Approved, [
            'status' => BookingStatus::Cancelled->value,
            'cancelled_at' => now(),
            'cancelled_by' => $admin->id,
            'cancellation_reason' => $reason,
        ], DeliveryKind::Cancelled, 'booking.cancelled', ['reason' => $reason]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>|null  $auditChanges
     */
    private function transition(Booking $booking, BookingStatus $from, array $values, DeliveryKind $kind, string $auditAction, ?array $auditChanges = null): void
    {
        DB::transaction(function () use ($booking, $from, $values, $kind, $auditAction, $auditChanges) {
            $changed = Booking::query()->whereKey($booking->id)->where('status', $from->value)
                ->update($values + ['updated_at' => now()]);

            if ($changed !== 1) {
                throw BookingActionRejected::stale();
            }

            // Fetch the current recipients while the updated booking is still locked.
            $current = Booking::query()->findOrFail($booking->id);
            $key = "booking:{$booking->id}:{$kind->value}";
            if ($kind === DeliveryKind::Approved) {
                $this->outbox->queueTicket($current, $kind, $key);
            } else {
                $this->outbox->queue($current->id, $kind, $current->email, $key);
            }
            AuditLog::record($auditAction, 'booking', $booking->id, $auditChanges);
        });
    }
}
