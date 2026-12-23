<?php

use App\Services\PaymentProofReader;
use Illuminate\Support\Facades\Schedule;

// Outbox safety net: re-queues emails whose job was lost or whose retry is due.
Schedule::command('notifications:dispatch-pending')->everyMinute()->withoutOverlapping();
Schedule::command('payments:queue-proof-reviews')->everyMinute()->withoutOverlapping()
    ->when(fn () => PaymentProofReader::enabled());
