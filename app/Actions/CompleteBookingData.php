<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Support\AgencyCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Lets a participant fill in previously uncollected data on an active booking. */
final class CompleteBookingData
{
    /** @return array{status: string, fields?: list<string>} */
    public function check(string $agencySuffix, string $agencyPrefix = AgencyCode::PREFIX): array
    {
        $booking = $this->booking(AgencyCode::fromSuffix($agencySuffix, $agencyPrefix))->first();
        if ($booking === null) {
            return ['status' => 'unavailable'];
        }

        $missing = $this->missing($booking);

        return $missing === [] ? ['status' => 'complete'] : ['status' => 'missing', 'fields' => array_keys($missing)];
    }

    /** @param array<string, mixed> $input Validated request data. */
    public function save(string $agencySuffix, array $input, string $agencyPrefix = AgencyCode::PREFIX): string
    {
        $agencyCode = AgencyCode::fromSuffix($agencySuffix, $agencyPrefix);

        return DB::transaction(function () use ($agencyCode, $input): string {
            $booking = $this->booking($agencyCode)->lockForUpdate()->first();
            if ($booking === null) {
                return 'unavailable';
            }

            $missing = $this->missing($booking);
            if ($missing === []) {
                return 'complete';
            }

            $changes = array_intersect_key($input, $missing);
            $errors = array_diff_key($missing, $changes);
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $booking->update($changes);
            AuditLog::record('booking.data_completed', 'booking', $booking->id, ['fields' => array_keys($changes)]);

            return 'saved';
        });
    }

    /** @return Builder<Booking> */
    private function booking(string $agencyCode): Builder
    {
        return Booking::query()
            ->select(['id', 'memorial_director_name', 'sender_account_name', 'price_idr'])
            ->where('agency_code', $agencyCode)
            ->whereIn('status', [BookingStatus::Pending, BookingStatus::Approved, BookingStatus::CheckedIn]);
    }

    /** @return array<string, string> Missing fields and their required-field messages. */
    private function missing(Booking $booking): array
    {
        $missing = [];
        if (blank($booking->memorial_director_name) || trim($booking->memorial_director_name) === '-') {
            $missing['memorial_director_name'] = 'Masukkan nama Memorial Director.';
        }
        if ($booking->price_idr > 0 && (blank($booking->sender_account_name) || trim((string) $booking->sender_account_name) === '-')) {
            $missing['sender_account_name'] = 'Masukkan nama pemilik rekening pengirim.';
        }

        return $missing;
    }
}
