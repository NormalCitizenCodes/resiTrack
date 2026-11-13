<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('residents', function (Blueprint $table) {
            // Date the resident started living in the barangay; total years of
            // residency is derived from this (see Resident::yearsOfResidency).
            $table->date('residency_start_date')->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('residents', function (Blueprint $table) {
            $table->dropColumn('residency_start_date');
        });
    }
};
