<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Lists rows that break the unique rules of migration 2026_12_01_000001, and adds the rules once none do. */
class CheckUniqueData extends Command
{
    protected $signature = 'data:check-unique {--apply : add the rules that no row breaks}';

    protected $description = 'Find repeated beneficiaries, logins and claims that should be unique';

    public function handle(): int
    {
        $migration = require database_path('migrations/2026_12_01_000001_add_unique_rules_for_benefits_and_logins.php');
        $clean = true;

        foreach ($migration::RULES as [$table, $columns, $where]) {
            $condition = $where !== null ? " where {$where}" : '';
            $repeated = DB::select("select {$columns}, count(*) as rows_found from {$table}{$condition} group by {$columns} having count(*) > 1");

            if ($repeated === []) {
                $this->components->info("{$table}: nothing repeats ({$columns}).");

                continue;
            }

            $clean = false;
            $this->components->warn("{$table}: ".count($repeated)." group(s) repeat ({$columns}).");
            $this->table(array_keys((array) $repeated[0]), array_map(fn (object $row) => (array) $row, array_slice($repeated, 0, 50)));
        }

        if ($this->option('apply')) {
            $migration->up();
            $this->components->info('Added every rule that no row breaks.');
        }

        return $clean ? self::SUCCESS : self::FAILURE;
    }
}
