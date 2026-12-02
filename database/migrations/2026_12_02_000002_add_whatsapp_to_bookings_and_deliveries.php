<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('whatsapp_phone', 14)->nullable();
        });
        Schema::table('notification_deliveries', function (Blueprint $table) {
            $table->string('channel', 8)->default('email');
        });
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_whatsapp_phone_check CHECK (whatsapp_phone ~ '^628[0-9]{8,11}$')");
        DB::statement("ALTER TABLE notification_deliveries ADD CONSTRAINT notification_deliveries_channel_check CHECK (channel = 'email' OR (channel = 'whatsapp' AND kind IN ('approved', 'resend')))");
    }

    public function down(): void
    {
        // An older queue worker must never treat a phone number as an email address.
        DB::table('notification_deliveries')->where('channel', 'whatsapp')->delete();
        Schema::table('notification_deliveries', function (Blueprint $table) {
            $table->dropColumn('channel');
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('whatsapp_phone');
        });
    }
};
