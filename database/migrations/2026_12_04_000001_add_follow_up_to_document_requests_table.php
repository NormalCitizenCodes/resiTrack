<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Follow-up on certificate requests nobody acted on (documents:follow-up): when the resident was
 * told a request is taking long, when they were reminded to pick it up, and when an unclaimed
 * certificate was closed. Each notice goes out once.
 *
 * The rules start fresh: requests already here when this runs are marked skip_follow_up, so the
 * first daily check does not send a burst of notices about requests that are months old. Staff
 * still see them flagged as waiting on their list and handle them by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_requests', function (Blueprint $table) {
            $table->timestamp('delay_notified_at')->nullable();
            $table->timestamp('pickup_reminded_at')->nullable();
            $table->timestamp('unclaimed_at')->nullable();
            $table->boolean('skip_follow_up')->default(false);
        });

        DB::table('document_requests')->update(['skip_follow_up' => true]);
    }

    public function down(): void
    {
        Schema::table('document_requests', function (Blueprint $table) {
            $table->dropColumn(['delay_notified_at', 'pickup_reminded_at', 'unclaimed_at', 'skip_follow_up']);
        });
    }
};
