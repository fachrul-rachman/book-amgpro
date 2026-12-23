<?php

namespace App\Jobs;

use App\Enums\PaymentProofReview;
use App\Models\Booking;
use App\Services\PaymentProofReader;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;

final class ReviewPaymentProof implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 45;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public int $bookingId) {}

    public function handle(PaymentProofReader $reader): void
    {
        $booking = $this->queuedBooking()->first();
        if ($booking === null) {
            return;
        }

        if (! PaymentProofReader::enabled()) {
            $this->queuedBooking()->update(['proof_review_status' => null]);

            return;
        }

        $key = (string) $booking->proof_object_key;
        $result = $reader->read($key);
        $amount = $result['amount_idr'] ?? null;
        $status = match (true) {
            ($result['kind'] ?? null) === 'not_transfer' => PaymentProofReview::NotTransfer,
            $amount === null => PaymentProofReview::ManualReview,
            $amount === $booking->price_idr => PaymentProofReview::Matched,
            default => PaymentProofReview::AmountMismatch,
        };

        $this->queuedBooking()
            ->where('proof_object_key', $key)
            ->where('price_idr', $booking->price_idr)
            ->update(['proof_review_status' => $status, 'proof_review_amount_idr' => $amount]);
    }

    public function failed(): void
    {
        $this->queuedBooking()->update(['proof_review_status' => PaymentProofReview::ManualReview]);
    }

    /** @return Builder<Booking> */
    private function queuedBooking(): Builder
    {
        return Booking::query()->awaitingProofReview()->whereKey($this->bookingId)
            ->where('proof_review_status', PaymentProofReview::Queued);
    }
}
