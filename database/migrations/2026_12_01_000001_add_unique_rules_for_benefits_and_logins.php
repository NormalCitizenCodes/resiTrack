<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Rules the code already follows, kept by the database too: one beneficiary row per person and
 * program, one login per resident record, and one claim a day when a program has no claim days.
 *
 * Plain SQL because the last one is a partial index (SQLite and PostgreSQL both have them, the
 * schema builder does not). Existing data that breaks a rule must not stop the site from starting
 * (the container runs migrations before it serves), so that rule is skipped and logged;
 * `php artisan data:check-unique` lists the rows to clean up and adds the rule afterwards.
 */
return new class extends Migration
{
    public const RULES = [
        'beneficiaries_program_resident_unique' => ['beneficiaries', 'program_id, resident_id', null],
        'users_resident_unique' => ['users', 'resident_id', 'resident_id is not null'],
        'program_claims_day_unique' => ['program_claims', 'program_id, resident_id, claim_date', 'schedule_id is null'],
    ];

    public function up(): void
    {
        foreach (self::RULES as $name => [$table, $columns, $where]) {
            $condition = $where !== null ? " where {$where}" : '';

            if (DB::select("select {$columns} from {$table}{$condition} group by {$columns} having count(*) > 1 limit 1") !== []) {
                Log::warning("{$table} has rows that repeat ({$columns}), so the unique rule {$name} was not added. Run: php artisan data:check-unique");

                continue;
            }

            DB::statement("create unique index if not exists {$name} on {$table} ({$columns}){$condition}");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::RULES) as $name) {
            DB::statement("drop index if exists {$name}");
        }
    }
};
