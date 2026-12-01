<?php

namespace App\Services;

use App\Models\Resident;
use App\Models\User;

/**
 * Deactivating or restoring a resident record, the same way wherever it is done from: the
 * record (so the model's own rules run), its portal login, and the audit trail. Who may do it
 * is decided by the caller.
 */
class ResidentStatus
{
    public function __construct(
        private readonly BeneficiaryService $beneficiaries,
        private readonly SectorClassificationService $classifier,
    ) {}

    public function deactivate(Resident $resident, User $actor): void
    {
        $this->set($resident, false, $actor);

        // Their slots go to someone else; restored residents apply again.
        $this->beneficiaries->endAllFor($resident, 'The resident record was deactivated.', $actor);
    }

    public function restore(Resident $resident, User $actor): void
    {
        $this->set($resident, true, $actor);
        $this->classifier->classify($resident);

        $account = $this->account($resident);

        if ($account !== null) {
            NotificationService::notifyAccountReactivated($account);
        }
    }

    private function set(Resident $resident, bool $active, User $actor): void
    {
        $resident->update(['is_active' => $active]);

        AuditLogger::record($active ? 'activate' : 'deactivate', 'residents', $resident->id, null, ['name' => $resident->full_name], $actor->id);

        $account = $this->account($resident);

        if ($account === null) {
            return;
        }

        $account->update([
            'is_active' => $active,
            'deactivated_at' => $active ? null : now(),
            'deactivated_by' => $active ? null : $actor->id,
        ]);

        AuditLogger::record(
            $active ? 'account_reactivated' : 'account_deactivated',
            'users',
            $account->id,
            ['is_active' => ! $active],
            ['is_active' => $active, 'barangay_id' => $resident->barangay_id, 'actor_id' => $actor->id],
            $actor->id,
        );
    }

    private function account(Resident $resident): ?User
    {
        return User::query()->where('resident_id', $resident->id)->first();
    }
}
