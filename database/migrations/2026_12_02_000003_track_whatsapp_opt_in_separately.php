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
            $table->boolean('whatsapp_opt_in')->default(false);
        });

        // Earlier versions stored a phone only when a participant gave consent.
        DB::table('bookings')->whereNotNull('whatsapp_phone')->update(['whatsapp_opt_in' => true]);
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_whatsapp_opt_in_check CHECK (NOT whatsapp_opt_in OR whatsapp_phone IS NOT NULL)');
    }

    public function down(): void
    {
        // The previous version treats every stored number as opted in.
        DB::table('bookings')->where('whatsapp_opt_in', false)->whereNotNull('whatsapp_phone')->update(['whatsapp_phone' => null]);
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('whatsapp_opt_in');
        });
    }
};
