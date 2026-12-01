<?php

namespace App\Console\Commands;

use App\Enums\DeliveryStatus;
use App\Jobs\SendNotification;
use App\Models\NotificationDelivery;
use Illuminate\Console\Command;

/**
 * Safety net for the outbox: re-queues deliveries that are still "queued" because their job was lost
 * or because a retry is due (after a back-off). Runs every minute from the scheduler.
 */
class DispatchPendingNotifications extends Command
{
    protected $signature = 'notifications:dispatch-pending';

    protected $description = 'Antrekan ulang email yang belum terkirim (pemulihan dan percobaan ulang)';

    public function handle(): int
    {
        $due = NotificationDelivery::query()
            ->where('status', DeliveryStatus::Queued->value)
            ->where('updated_at', '<=', now()->subSeconds(NotificationDelivery::FIRST_GRACE_SECONDS))
            ->oldest('updated_at')->limit(200)->get()
            ->filter(fn (NotificationDelivery $d) => $d->isDue(now()));

        foreach ($due as $delivery) {
            SendNotification::dispatch($delivery->id);
        }

        $this->info("Diantrekan: {$due->count()}");

        return self::SUCCESS;
    }
}
