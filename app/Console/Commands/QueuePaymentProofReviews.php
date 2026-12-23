<?php

namespace App\Console\Commands;

use App\Enums\PaymentProofReview;
use App\Jobs\ReviewPaymentProof;
use App\Models\Booking;
use App\Services\PaymentProofReader;
use Illuminate\Console\Command;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

final class QueuePaymentProofReviews extends Command
{
    private const MAX_QUEUED = 12;

    protected $signature = 'payments:queue-proof-reviews';

    protected $description = 'Antrekan pemeriksaan lampiran untuk pemesanan berbayar yang masih menunggu';

    public function handle(): int
    {
        if (! PaymentProofReader::enabled()) {
            return self::SUCCESS;
        }

        $queue = Queue::connection();
        if (! $queue instanceof DatabaseQueue || $queue->getDatabase() !== DB::connection()) {
            $this->error('Pemeriksaan bukti transfer memerlukan antrean pada database aplikasi.');

            return self::FAILURE;
        }

        $name = $queue->getQueue(null).'-proof-reviews';
        $slots = self::MAX_QUEUED - $queue->size($name);
        if ($slots <= 0) {
            return self::SUCCESS;
        }

        $count = DB::transaction(function () use ($name, $slots) {
            $bookings = Booking::query()->awaitingProofReview()->whereNull('proof_review_status')
                ->oldest('id')->limit($slots)->lock('FOR UPDATE SKIP LOCKED')->get(['id']);

            foreach ($bookings as $booking) {
                // The marker and database job commit together, so a restart cannot leave a gap.
                $booking->update(['proof_review_status' => PaymentProofReview::Queued]);
                Bus::dispatch((new ReviewPaymentProof($booking->id))->onQueue($name)->beforeCommit());
            }

            return $bookings->count();
        });
        $this->info("Diantrekan: {$count}");

        return self::SUCCESS;
    }
}
