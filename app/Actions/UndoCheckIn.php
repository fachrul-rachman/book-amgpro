<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Exceptions\BookingActionRejected;
use App\Models\AuditLog;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;

/**
 * A Main Admin takes back a mistaken check-in: Checked-in -> Approved, with a reason. The same QR works again,
 * the agency code stays reserved, and the history keeps who admitted the person and when.
 */
class UndoCheckIn
{
    /** @throws BookingActionRejected */
    public function handle(Booking $booking, string $reason): void
    {
        DB::transaction(function () use ($booking, $reason) {
            $current = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if ($current->status !== BookingStatus::CheckedIn) {
                throw BookingActionRejected::stale();
            }

            $original = [
                'checked_in_at' => $current->checked_in_at?->toIso8601String(),
                'checked_in_by' => $current->checked_in_by,
                'method' => $current->check_in_method,
            ];

            $changed = Booking::query()->whereKey($current->id)->where('status', BookingStatus::CheckedIn->value)->update([
                'status' => BookingStatus::Approved->value,
                'checked_in_at' => null,
                'checked_in_by' => null,
                'check_in_method' => null,
                'updated_at' => now(),
            ]);

            if ($changed !== 1) {
                throw BookingActionRejected::stale();
            }

            AuditLog::record('booking.check_in_undone', 'booking', $current->id, ['reason' => $reason, ...$original]);
        });
    }
}
