<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('password_recovery_requests', function (Blueprint $table) {
            // Who must approve this request: a resident's goes to bhw, a bhw's to barangay_admin
            // (or super_admin if their barangay currently has none), a barangay_admin's to
            // super_admin. Set once when the request is created, so the review queue is a plain
            // filter instead of re-deriving it from the target account's role every time.
            $table->string('reviewer_role')->default('bhw')->after('barangay_id');
        });
    }

    public function down(): void
    {
        Schema::table('password_recovery_requests', function (Blueprint $table) {
            $table->dropColumn('reviewer_role');
        });
    }
};
