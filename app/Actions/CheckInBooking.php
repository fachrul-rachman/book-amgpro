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
 * All entry points lock the same booking rows before changing Approved tickets and recording attendance.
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

        return $id === null ? $this->result(self::INVALID) : $this->consume([(int) $id], 'scan', $operator)[(int) $id];
    }

    /** @return array{outcome: string, name: string|null, at: string|null} */
    public function manual(int $bookingId, User $operator): array
    {
        return $this->manualMany([$bookingId], $operator)[$bookingId];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{outcome: string, name: string|null, at: string|null}>
     */
    public function manualMany(array $ids, User $operator): array
    {
        return $this->consume($ids, 'manual', $operator);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{outcome: string, name: string|null, at: string|null}>
     */
    private function consume(array $ids, string $method, User $operator): array
    {
        return DB::transaction(function () use ($ids, $method, $operator) {
            // Always lock in ID order so overlapping groups cannot deadlock each other.
            $bookings = Booking::query()->orderBy('id')->lockForUpdate()->findMany($ids)->keyBy('id');
            $approved = $bookings->filter(fn (Booking $booking) => $booking->status === BookingStatus::Approved)->keys()->all();
            $now = now();

            if ($approved !== []) {
                $changed = Booking::query()->whereKey($approved)->where('status', BookingStatus::Approved->value)->update([
                    'status' => BookingStatus::CheckedIn->value,
                    'checked_in_at' => $now,
                    'checked_in_by' => $operator->id,
                    'check_in_method' => $method,
                    'updated_at' => $now,
                ]);

                if ($changed !== count($approved)) {
                    throw new \LogicException('A locked check-in target changed unexpectedly.');
                }

                foreach ($approved as $id) {
                    AuditLog::record('booking.checked_in', 'booking', $id, ['method' => $method]);
                }
            }

            $results = [];
            foreach ($ids as $id) {
                $booking = $bookings->get($id);
                $results[$id] = match ($booking?->status) {
                    BookingStatus::Approved => $this->result(self::SUCCESS, $booking->full_name, $now),
                    BookingStatus::CheckedIn => $this->result(self::USED, null, $booking->checked_in_at),
                    BookingStatus::Cancelled => $this->result(self::CANCELLED),
                    default => $this->result(self::INVALID),
                };
            }

            return $results;
        });
    }

    /** @return array{outcome: string, name: string|null, at: string|null} */
    private function result(string $outcome, ?string $name = null, ?\DateTimeInterface $at = null): array
    {
        return ['outcome' => $outcome, 'name' => $name, 'at' => LocalTime::display($at, 'd/m/Y H:i:s')];
    }
}
