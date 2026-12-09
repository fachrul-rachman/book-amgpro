<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Corrects participant data and honors requests to stop WhatsApp delivery. */
class CorrectBooking
{
    public function handle(Booking $booking, string $fullName, string $email, bool $removeWhatsApp = false, ?string $memorialDirectorName = null, ?string $whatsappPhone = null): void
    {
        DB::transaction(function () use ($booking, $fullName, $email, $removeWhatsApp, $memorialDirectorName, $whatsappPhone) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $new = array_filter([
                'full_name' => $fullName,
                'email' => Str::lower($email),
                'memorial_director_name' => $memorialDirectorName,
                'whatsapp_phone' => $whatsappPhone,
            ], fn (?string $value) => $value !== null);
            $changes = [];

            foreach ($new as $field => $value) {
                if ($locked->{$field} !== $value) {
                    $changes[$field] = match ($field) {
                        'full_name', 'email' => [$locked->{$field}, $value],
                        default => true,
                    };
                }
            }

            if ($changes !== []) {
                $locked->update($new);
                AuditLog::record('booking.corrected', 'booking', $booking->id, $changes);
            }

            if ($removeWhatsApp && $locked->whatsapp_opt_in) {
                $locked->update(['whatsapp_opt_in' => false]);
                AuditLog::record('booking.whatsapp_opt_out', 'booking', $booking->id);
            }
        });
    }
}
