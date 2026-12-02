<?php

namespace App\Console\Commands;

use App\Enums\DeliveryStatus;
use App\Jobs\SendNotification;
use App\Models\NotificationDelivery;
use App\Services\Outbox;
use Illuminate\Console\Command;

/**
 * Safety net for the outbox: re-queues deliveries that are still "queued" because their job was lost
 * or because a retry is due (after a back-off). Runs every minute from the scheduler.
 */
class DispatchPendingNotifications extends Command
{
    private const BATCH_SIZE = 200;

    protected $signature = 'notifications:dispatch-pending';

    protected $description = 'Antrekan ulang pesan yang belum terkirim (pemulihan dan percobaan ulang)';

    public function handle(Outbox $outbox): int
    {
        $waiting = $outbox->pendingCommands();
        $now = now();
        $due = NotificationDelivery::query()
            ->where('status', DeliveryStatus::Queued->value)
            ->where('updated_at', '<=', now()->subSeconds(NotificationDelivery::FIRST_GRACE_SECONDS))
            ->oldest('updated_at')->orderBy('id')->lazy(self::BATCH_SIZE);

        $queued = 0;
        foreach ($due as $delivery) {
            if (isset($waiting[serialize(new SendNotification($delivery->id))])
                || ! $delivery->isDue($now)
                || ! $outbox->dispatch($delivery->id, $now)) {
                continue;
            }

            $queued++;
            if ($queued === self::BATCH_SIZE) {
                break;
            }
        }

        $this->info("Diantrekan: {$queued}");

        return self::SUCCESS;
    }
}
