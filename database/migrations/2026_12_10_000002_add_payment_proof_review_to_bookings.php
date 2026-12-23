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
            $table->string('proof_review_status')->nullable();
            $table->bigInteger('proof_review_amount_idr')->nullable();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE bookings ADD CONSTRAINT bookings_proof_review_check CHECK (
                CASE proof_review_status
                    WHEN 'matched' THEN proof_review_amount_idr IS NOT DISTINCT FROM price_idr
                    WHEN 'amount_mismatch' THEN proof_review_amount_idr IS NOT NULL
                        AND proof_review_amount_idr > 0 AND proof_review_amount_idr <> price_idr
                    ELSE (proof_review_status IS NULL OR proof_review_status IN ('queued', 'not_transfer', 'manual_review'))
                        AND proof_review_amount_idr IS NULL
                END
                AND (proof_review_status IS NULL OR (price_idr > 0 AND proof_object_key IS NOT NULL))
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE bookings DROP CONSTRAINT bookings_proof_review_check');

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['proof_review_status', 'proof_review_amount_idr']);
        });
    }
};
