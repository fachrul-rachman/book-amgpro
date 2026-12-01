<?php

namespace App\Services;

use App\Enums\DeliveryKind;
use App\Enums\DeliveryStatus;
use App\Jobs\SendNotification;
use App\Models\NotificationDelivery;
use Illuminate\Support\Facades\DB;

/** Records "this email is owed" inside the caller's transaction; the send is queued only after that commits. */
class Outbox
{
    public function queue(int $bookingId, DeliveryKind $kind, string $recipient, string $deduplicationKey): NotificationDelivery
    {
        $delivery = NotificationDelivery::query()->create([
            'booking_id' => $bookingId,
            'kind' => $kind,
            'recipient' => $recipient,
            'status' => DeliveryStatus::Queued,
            'deduplication_key' => $deduplicationKey,
        ]);

        DB::afterCommit(fn () => SendNotification::dispatch($delivery->id));

        return $delivery;
    }
}
