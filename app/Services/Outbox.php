<?php

namespace App\Services;

use App\Enums\DeliveryKind;
use App\Enums\DeliveryStatus;
use App\Jobs\SendNotification;
use App\Models\Booking;
use App\Models\NotificationDelivery;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/** Records delivery intent inside the caller's transaction and queues the job after commit. */
class Outbox
{
    // Laravel stores the serialized job here, including its delivery ID, even for jobs queued by older builds.
    private const QUEUED_COMMAND = "payload::jsonb #>> '{data,command}'";

    public function queueTicket(Booking $booking, DeliveryKind $kind, string $deduplicationKey): void
    {
        $this->queue($booking->id, $kind, $booking->email, $deduplicationKey);

        if ($booking->whatsapp_phone !== null && $booking->whatsapp_opt_in && config('services.whatsapp.enabled')) {
            $this->queue($booking->id, $kind, $booking->whatsapp_phone, $deduplicationKey.':whatsapp', NotificationDelivery::WHATSAPP);
        }
    }

    public function queue(int $bookingId, DeliveryKind $kind, string $recipient, string $deduplicationKey, string $channel = NotificationDelivery::EMAIL): NotificationDelivery
    {
        $delivery = NotificationDelivery::query()->create([
            'booking_id' => $bookingId,
            'kind' => $kind,
            'channel' => $channel,
            'recipient' => $recipient,
            'status' => DeliveryStatus::Queued,
            'deduplication_key' => $deduplicationKey,
        ]);

        DB::afterCommit(fn () => $this->dispatch($delivery->id));

        return $delivery;
    }

    /** @return array<string, true> */
    public function pendingCommands(): array
    {
        $commands = $this->databaseJobs()?->selectRaw(self::QUEUED_COMMAND.' as command')->pluck('command')
            ->filter(fn ($command) => is_string($command))->all() ?? [];

        return array_fill_keys($commands, true);
    }

    public function dispatch(int $deliveryId, ?CarbonInterface $dueAt = null): bool
    {
        $job = new SendNotification($deliveryId);
        $jobs = $this->databaseJobs();
        if ($jobs === null) {
            Bus::dispatch($job);

            return true;
        }

        return DB::transaction(function () use ($deliveryId, $dueAt, $job, $jobs): bool {
            // The initial dispatch and the scheduler can race after a booking commits.
            $delivery = NotificationDelivery::query()->whereKey($deliveryId)->lockForUpdate()->first();
            if ($delivery?->status !== DeliveryStatus::Queued || ($dueAt !== null && ! $delivery->isDue($dueAt))) {
                return false;
            }

            if ($jobs->whereRaw(self::QUEUED_COMMAND.' = ?', [serialize($job)])->exists()) {
                return false;
            }

            Bus::dispatch($job);

            return true;
        });
    }

    private function databaseJobs(): ?Builder
    {
        $queue = Queue::connection();
        if (! $queue instanceof DatabaseQueue) {
            return null;
        }

        return $queue->getDatabase()->table(config("queue.connections.{$queue->getConnectionName()}.table"))
            ->where('queue', $queue->getQueue(null));
    }
}
