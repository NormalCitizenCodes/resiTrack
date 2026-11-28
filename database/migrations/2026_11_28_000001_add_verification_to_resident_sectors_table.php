<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A sector tag starts as "eligible" (the rules matched) and counts for programs,
     * announcements and reports only once barangay staff verify it. Every tag that exists
     * now came from records staff entered, so they are all treated as verified already.
     */
    public function up(): void
    {
        Schema::table('resident_sectors', function (Blueprint $table) {
            $table->timestamp('verified_at')->nullable()->after('assigned_at');
            $table->foreignId('verified_by')->nullable()->after('verified_at')->constrained('users')->nullOnDelete();
            $table->index(['sector_id', 'verified_at']);
        });

        DB::table('resident_sectors')->update([
            'verified_at' => DB::raw('coalesce(assigned_at, created_at, current_timestamp)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('resident_sectors', function (Blueprint $table) {
            $table->dropIndex(['sector_id', 'verified_at']);
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn('verified_at');
        });
    }
};
