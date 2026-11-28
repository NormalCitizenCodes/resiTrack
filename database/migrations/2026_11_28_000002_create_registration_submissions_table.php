<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A self-registered resident's RBI form, filled in by them instead of by a BHW at the hall.
     * One per account: sending it again after it is returned updates the same row. Barangay
     * staff approve it (which creates the resident record) or send it back with a note.
     */
    public function up(): void
    {
        Schema::create('registration_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('barangay_id')->constrained('barangays')->cascadeOnDelete();
            $table->string('status', 20)->default('pending'); // pending, returned, approved
            $table->json('data');
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('resident_id')->nullable()->constrained('residents')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index(['barangay_id', 'status']);
        });

        Schema::create('registration_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained('registration_submissions')->cascadeOnDelete();
            $table->string('type', 30); // valid_id, pwd_id, solo_parent_id, prenatal_record, other
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 100);
            $table->unsignedInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_documents');
        Schema::dropIfExists('registration_submissions');
    }
};
