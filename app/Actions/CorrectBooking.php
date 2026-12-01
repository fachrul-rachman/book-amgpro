<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Fixes a typo in the participant's name or email. Agency code, price and level never change. */
class CorrectBooking
{
    public function handle(Booking $booking, string $fullName, string $email): void
    {
        DB::transaction(function () use ($booking, $fullName, $email) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $new = ['full_name' => $fullName, 'email' => Str::lower($email)];
            $changes = [];

            foreach ($new as $field => $value) {
                if ($locked->{$field} !== $value) {
                    $changes[$field] = [$locked->{$field}, $value];
                }
            }

            if ($changes === []) {
                return;
            }

            $locked->update($new);
            AuditLog::record('booking.corrected', 'booking', $booking->id, $changes);
        });
    }
}
