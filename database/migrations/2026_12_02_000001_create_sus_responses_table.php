<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sus_responses', function (Blueprint $table) {
            $table->id();
            $table->uuid('answer_key')->unique(); // one per opened form, so a double tap is one answer
            $table->string('role', 20)->index();
            $table->string('barangay', 100);
            $table->string('age_group', 20);
            $table->string('device', 20);
            $table->string('web_use', 20);
            $table->json('tasks');
            $table->string('tasks_other', 150)->nullable();

            foreach (range(1, 10) as $number) {
                $table->unsignedTinyInteger("q{$number}");
            }

            $table->decimal('score', 4, 1);
            $table->string('name', 150)->nullable();
            $table->string('email', 150)->nullable();
            $table->text('comments')->nullable();
            $table->timestamps();
        });

        // Supabase can publish tables through its own API. Laravel connects as the owner, so it
        // needs no policy, and with none nobody else can read this one.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('alter table sus_responses enable row level security');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sus_responses');
    }
};
