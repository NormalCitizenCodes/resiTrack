<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('program_applications', function (Blueprint $table) {
            // Optional message from the applicant; editable while still pending.
            $table->text('notes')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('program_applications', function (Blueprint $table) {
            $table->dropColumn('notes');
        });
    }
};
