<?php

namespace App\Console\Commands;

use App\Services\SectorClassificationService;
use Illuminate\Console\Command;

class RefreshSectorAges extends Command
{
    protected $signature = 'sectors:refresh-ages';

    protected $description = 'Update sector tags that depend on age (Senior Citizen, Out-of-School Youth) for residents whose birthday changed them';

    public function handle(SectorClassificationService $classifier): int
    {
        $changed = $classifier->refreshForAge();

        $this->components->info($changed === 0 ? 'No sector tags changed with age.' : "Updated {$changed} resident(s) whose age changed their sectors.");

        return self::SUCCESS;
    }
}
