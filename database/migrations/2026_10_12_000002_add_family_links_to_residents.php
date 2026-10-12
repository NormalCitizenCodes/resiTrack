<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Family links: a resident's mother, father and guardian, each another resident of the
 * same barangay. Children, grandchildren and siblings are worked out from these, so they
 * are never stored twice. All optional: many parents are not in the records, and most
 * adults are never given any.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('residents', function (Blueprint $table) {
            $table->foreignId('mother_resident_id')->nullable()->after('household_id')->constrained('residents')->nullOnDelete();
            $table->foreignId('father_resident_id')->nullable()->after('mother_resident_id')->constrained('residents')->nullOnDelete();
            $table->foreignId('guardian_resident_id')->nullable()->after('father_resident_id')->constrained('residents')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('residents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('guardian_resident_id');
            $table->dropConstrainedForeignId('father_resident_id');
            $table->dropConstrainedForeignId('mother_resident_id');
        });
    }
};
