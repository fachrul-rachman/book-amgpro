<?php

namespace App\Jobs;

use App\Models\NotificationDelivery;
use App\Services\NotificationSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/** Sends one outbox row. One try per job: retries are driven by the scheduler's back-off (see DispatchPendingNotifications). */
class SendNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public int $deliveryId) {}

    /** @return list<object> */
    public function middleware(): array
    {
        // Never two workers on the same delivery at once.
        return [(new WithoutOverlapping("delivery-{$this->deliveryId}"))->dontRelease()->expireAfter(60)];
    }

    public function handle(NotificationSender $sender): void
    {
        $delivery = NotificationDelivery::query()->find($this->deliveryId);

        if ($delivery !== null) {
            $sender->send($delivery);
        }
    }
}
