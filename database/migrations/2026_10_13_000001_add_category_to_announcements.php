<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each announcement gets a type (emergency, program, event, health or general), so residents
 * can filter the list and an emergency stands out. Posts made before this are general.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->string('category', 20)->default('general')->after('content');
            $table->index(['barangay_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropIndex(['barangay_id', 'category']);
            $table->dropColumn('category');
        });
    }
};
