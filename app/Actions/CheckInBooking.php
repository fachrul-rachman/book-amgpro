<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\User;
use App\Services\TicketQr;
use App\Support\LocalTime;
use Illuminate\Support\Facades\DB;

/**
 * Admits a participant: Approved -> Checked-in, by scanning the QR or by confirming a search result.
 * Both ways run the same single conditional UPDATE ("only if still Approved"), so two scanners, a scanner and
 * a manual check-in, or a check-in and a cancellation at the same moment can never both succeed.
 */
class CheckInBooking
{
    public const SUCCESS = 'success';

    public const USED = 'used';

    public const CANCELLED = 'cancelled';

    public const INVALID = 'invalid';

    public function __construct(private TicketQr $qr) {}

    /** @return array{outcome: string, name: string|null, at: string|null} */
    public function scan(string $token, User $operator): array
    {
        // Junk is refused before any database lookup.
        if (preg_match(TicketQr::FORMAT, $token) !== 1) {
            return $this->result(self::INVALID);
        }

        $id = Booking::query()->where('qr_token_hash', $this->qr->hash($token))->value('id');

        return $id === null ? $this->result(self::INVALID) : $this->consume((int) $id, 'scan', $operator);
    }

    /** @return array{outcome: string, name: string|null, at: string|null} */
    public function manual(int $bookingId, User $operator): array
    {
        return $this->consume($bookingId, 'manual', $operator);
    }

    /** @return array{outcome: string, name: string|null, at: string|null} */
    private function consume(int $bookingId, string $method, User $operator): array
    {
        return DB::transaction(function () use ($bookingId, $method, $operator) {
            $changed = Booking::query()->whereKey($bookingId)->where('status', BookingStatus::Approved->value)->update([
                'status' => BookingStatus::CheckedIn->value,
                'checked_in_at' => now(),
                'checked_in_by' => $operator->id,
                'check_in_method' => $method,
                'updated_at' => now(),
            ]);

            $booking = Booking::query()->find($bookingId);

            if ($changed === 1 && $booking !== null) {
                AuditLog::record('booking.checked_in', 'booking', $bookingId, ['method' => $method]);

                return $this->result(self::SUCCESS, $booking->full_name, $booking->checked_in_at);
            }

            // Not admitted: say why, from the state the winner left behind.
            return match ($booking?->status) {
                BookingStatus::CheckedIn => $this->result(self::USED, null, $booking->checked_in_at),
                BookingStatus::Cancelled => $this->result(self::CANCELLED),
                default => $this->result(self::INVALID),
            };
        });
    }

    /** @return array{outcome: string, name: string|null, at: string|null} */
    private function result(string $outcome, ?string $name = null, ?\DateTimeInterface $at = null): array
    {
        return ['outcome' => $outcome, 'name' => $name, 'at' => LocalTime::display($at, 'd/m/Y H:i:s')];
    }
}
