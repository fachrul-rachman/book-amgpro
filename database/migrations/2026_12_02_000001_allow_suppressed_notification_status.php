<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** "suppressed": a queued approval email that was deliberately not sent (the ticket was cancelled first). */
    public function up(): void
    {
        DB::statement('ALTER TABLE notification_deliveries DROP CONSTRAINT notification_deliveries_status_check');
        DB::statement("ALTER TABLE notification_deliveries ADD CONSTRAINT notification_deliveries_status_check CHECK (status IN ('queued', 'accepted', 'failed', 'unknown', 'suppressed'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE notification_deliveries DROP CONSTRAINT notification_deliveries_status_check');
        DB::statement("ALTER TABLE notification_deliveries ADD CONSTRAINT notification_deliveries_status_check CHECK (status IN ('queued', 'accepted', 'failed', 'unknown'))");
    }
};
