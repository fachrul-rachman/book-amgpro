<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE eligible_agencies DROP CONSTRAINT eligible_agencies_code_check, ADD CONSTRAINT eligible_agencies_code_check CHECK (agency_code ~ '^(AZHR|BASIC)[0-9]{1,10}$')");
        DB::statement("ALTER TABLE bookings DROP CONSTRAINT bookings_agency_code_check, ADD CONSTRAINT bookings_agency_code_check CHECK (agency_code ~ '^(AZHR|BASIC)[0-9]{1,10}$')");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE eligible_agencies DROP CONSTRAINT eligible_agencies_code_check, ADD CONSTRAINT eligible_agencies_code_check CHECK (agency_code ~ '^AZHR[0-9]{1,10}$')");
        DB::statement("ALTER TABLE bookings DROP CONSTRAINT bookings_agency_code_check, ADD CONSTRAINT bookings_agency_code_check CHECK (agency_code ~ '^AZHR[0-9]{1,10}$')");
    }
};
