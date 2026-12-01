<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Singleton: exactly one row (id = 1), created empty and filled by Main Admin.
        Schema::create('event_settings', function (Blueprint $table) {
            $table->smallInteger('id')->primary();
            $table->string('event_name')->nullable();
            $table->string('banner_object_key')->nullable();
            $table->string('bank_name')->nullable();
            $table->text('bank_account_number')->nullable();
            $table->string('bank_account_holder')->nullable();
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE event_settings ADD CONSTRAINT event_settings_singleton CHECK (id = 1)');
        DB::table('event_settings')->insert(['id' => 1]);

        // Three fixed ticket types. Schedule is optional so paid launch never waits for the free phase.
        Schema::create('ticket_types', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->bigInteger('price_idr')->default(0);
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE ticket_types ADD CONSTRAINT ticket_types_code_check CHECK (code IN ('early_bird_1', 'early_bird_2', 'free'))");
        DB::statement('ALTER TABLE ticket_types ADD CONSTRAINT ticket_types_price_check CHECK (price_idr >= 0)');
        DB::statement("ALTER TABLE ticket_types ADD CONSTRAINT ticket_types_free_price_check CHECK (code <> 'free' OR price_idr = 0)");
        DB::statement("ALTER TABLE ticket_types ADD CONSTRAINT ticket_types_paid_price_check CHECK (code = 'free' OR starts_at IS NULL OR price_idr > 0)");
        DB::statement('ALTER TABLE ticket_types ADD CONSTRAINT ticket_types_interval_check CHECK ((starts_at IS NULL) = (ends_at IS NULL) AND (starts_at IS NULL OR starts_at < ends_at))');
        // Half-open [starts_at, ends_at): consecutive phases may touch, never overlap.
        // The WHERE clause matters: a range with NULL bounds would be unbounded, not empty.
        DB::statement("ALTER TABLE ticket_types ADD CONSTRAINT ticket_types_no_overlap EXCLUDE USING gist (tstzrange(starts_at, ends_at, '[)') WITH &&) WHERE (starts_at IS NOT NULL)");

        $now = now();
        DB::table('ticket_types')->insert(
            array_map(
                fn (string $code) => ['code' => $code, 'price_idr' => 0, 'created_at' => $now, 'updated_at' => $now],
                ['early_bird_1', 'early_bird_2', 'free'],
            ),
        );

        // Not a foreign-key target: paid bookings need no row and rows may be deleted freely.
        Schema::create('eligible_agencies', function (Blueprint $table) {
            $table->text('agency_code')->primary();
            $table->string('full_name');
            $table->string('level');
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE eligible_agencies ADD CONSTRAINT eligible_agencies_code_check CHECK (agency_code ~ '^AZHR[0-9]{1,10}$')");
        DB::statement("ALTER TABLE eligible_agencies ADD CONSTRAINT eligible_agencies_text_check CHECK (btrim(full_name) <> '' AND btrim(level) <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('eligible_agencies');
        Schema::dropIfExists('ticket_types');
        Schema::dropIfExists('event_settings');
    }
};
