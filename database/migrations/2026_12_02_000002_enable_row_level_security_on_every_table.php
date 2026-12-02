<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Supabase can publish every table through its own API, which opens with a key that is not a
     * secret. Row level security with no policy shuts that door. Laravel connects as the owner of
     * the tables, which the rule does not apply to, so the app reads and writes as before.
     *
     * Turning it on used to be a manual step after each deploy, and nine tables were missed
     * (concerns, document requests, registration forms and their documents among them). This
     * turns it on for every table that exists so far. A table made by a later migration must turn
     * it on itself, as sus_responses does: RowLevelSecurityTest checks that.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $unlocked = DB::select('select tablename from pg_tables where schemaname = current_schema() and not rowsecurity');

        foreach ($unlocked as $table) {
            $name = str_replace('"', '""', (string) $table->tablename);

            DB::statement("alter table \"{$name}\" enable row level security");
        }
    }

    /**
     * Nothing to undo: leaving the tables locked is the safe state.
     */
    public function down(): void {}
};
