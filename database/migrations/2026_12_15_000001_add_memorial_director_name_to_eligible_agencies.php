<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eligible_agencies', function (Blueprint $table) {
            $table->string('memorial_director_name')->default('-');
        });
    }

    public function down(): void
    {
        Schema::table('eligible_agencies', function (Blueprint $table) {
            $table->dropColumn('memorial_director_name');
        });
    }
};
