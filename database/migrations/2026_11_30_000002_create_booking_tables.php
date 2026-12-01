<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->text('agency_code');
            $table->string('full_name');
            $table->string('email');
            $table->string('level');
            $table->foreignId('ticket_type_id')->constrained('ticket_types');
            $table->bigInteger('price_idr'); // price agreed at registration (snapshot)
            $table->string('status');
            $table->string('proof_object_key')->nullable();
            $table->string('qr_token_hash')->nullable()->unique(); // lookup
            $table->text('qr_token_ciphertext')->nullable(); // encrypted original, for resend
            $table->timestampTz('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestampTz('rejected_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users');
            $table->text('rejection_reason')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->text('cancellation_reason')->nullable();
            $table->timestampTz('checked_in_at')->nullable();
            $table->foreignId('checked_in_by')->nullable()->constrained('users');
            $table->string('check_in_method')->nullable();
            $table->timestampsTz();
        });

        // One active booking per agency code, across all ticket types. Rejected/cancelled release the code.
        DB::statement("CREATE UNIQUE INDEX bookings_one_active_per_agency ON bookings (agency_code) WHERE status IN ('pending', 'approved', 'checked_in')");

        $checks = [
            'status' => "status IN ('pending', 'approved', 'rejected', 'cancelled', 'checked_in')",
            'agency_code' => "agency_code ~ '^AZHR[0-9]{1,10}$'",
            'text' => "btrim(full_name) <> '' AND btrim(email) <> '' AND btrim(level) <> ''",
            'price' => 'price_idr >= 0',
            // Paid bookings (price > 0) must carry a transfer proof.
            'proof' => 'price_idr = 0 OR proof_object_key IS NOT NULL',
            // A QR exists exactly for tickets that were ever approved.
            'qr' => "(status IN ('approved', 'checked_in', 'cancelled')) = (qr_token_hash IS NOT NULL) AND (qr_token_hash IS NULL) = (qr_token_ciphertext IS NULL)",
            'approved' => "(status NOT IN ('approved', 'checked_in', 'cancelled')) OR approved_at IS NOT NULL",
            'rejected' => "(status = 'rejected') = (rejected_at IS NOT NULL) AND (status <> 'rejected' OR COALESCE(btrim(rejection_reason), '') <> '')",
            'cancelled' => "(status = 'cancelled') = (cancelled_at IS NOT NULL) AND (status <> 'cancelled' OR COALESCE(btrim(cancellation_reason), '') <> '')",
            'checked_in' => "(status = 'checked_in') = (checked_in_at IS NOT NULL) AND (status <> 'checked_in' OR (checked_in_by IS NOT NULL AND check_in_method IN ('scan', 'manual')))",
        ];
        foreach ($checks as $name => $sql) {
            DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_{$name}_check CHECK ({$sql})");
        }

        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings');
            $table->string('kind');
            $table->string('recipient');
            $table->string('status');
            $table->string('deduplication_key')->unique();
            $table->string('provider_message_id')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error_code')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE notification_deliveries ADD CONSTRAINT notification_deliveries_kind_check CHECK (kind IN ('approved', 'rejected', 'cancelled', 'resend'))");
        DB::statement("ALTER TABLE notification_deliveries ADD CONSTRAINT notification_deliveries_status_check CHECK (status IN ('queued', 'accepted', 'failed', 'unknown'))");

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users'); // null: system / public action
            $table->string('action');
            $table->string('entity_type');
            $table->string('entity_id');
            $table->jsonb('changes')->nullable(); // sanitized: never tokens, proofs or secrets
            $table->timestampTz('created_at');
        });

        // Append-only: the application cannot edit or delete audit history.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_logs_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'audit_logs is append-only';
            END;
            $$ LANGUAGE plpgsql
        SQL);
        DB::statement('CREATE TRIGGER audit_logs_append_only BEFORE UPDATE OR DELETE ON audit_logs FOR EACH ROW EXECUTE FUNCTION audit_logs_append_only()');
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        DB::statement('DROP FUNCTION IF EXISTS audit_logs_append_only()');
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('bookings');
    }
};
