<?php

namespace App\Console\Commands;

use App\Models\RegistrationDocument;
use App\Models\RegistrationSubmission;
use Illuminate\Console\Command;

class PurgeRegistrationDocuments extends Command
{
    protected $signature = 'registrations:purge-documents';

    protected $description = 'Delete the ID files of registrations decided more than the retention period ago';

    public function handle(): int
    {
        $removed = 0;

        RegistrationSubmission::query()
            ->whereIn('status', [RegistrationSubmission::STATUS_APPROVED, RegistrationSubmission::STATUS_REJECTED])
            ->whereRaw('coalesce(reviewed_at, updated_at) <= ?', [now()->subDays(RegistrationDocument::RETENTION_DAYS)->toDateTimeString()])
            ->whereHas('documents')
            ->with('user:id,name')
            ->eachById(function (RegistrationSubmission $submission) use (&$removed): void {
                $removed += $submission->purgeDocuments(RegistrationDocument::RETENTION_DAYS.' days after the decision');
            });

        $this->components->info($removed === 0 ? 'No registration files were due for deletion.' : "Deleted {$removed} registration file(s).");

        return self::SUCCESS;
    }
}
