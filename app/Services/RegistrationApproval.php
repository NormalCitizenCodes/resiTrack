<?php

namespace App\Services;

use App\Models\RegistrationSubmission;
use App\Models\Resident;
use App\Models\ResidentSector;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Turns a self-registered account into a profiled resident: either a BHW or the secretary
 * approves the RBI form the resident sent online, or (the in-person fallback) staff fill in
 * the resident form for them. Both end in linkAccount().
 */
class RegistrationApproval
{
    public function __construct(
        private readonly SectorClassificationService $classifier,
        private readonly DuplicateDetectionService $duplicates,
        private readonly PregnancyStatus $pregnancy,
    ) {}

    /**
     * Creates the resident record from the submitted form and links the account. The sector
     * tags the form earns start as eligible; the ones in $verifyCodes (the staff member checked
     * their proof while reviewing) are verified at once.
     *
     * @param  array<int, string>  $verifyCodes
     * @return Resident|null null when the registration was already handled (another staff
     *                       member approved it first, or it is no longer waiting)
     */
    public function approve(RegistrationSubmission $submission, User $staff, array $verifyCodes = []): ?Resident
    {
        $resident = DB::transaction(function () use ($submission, $staff) {
            // Two staff members can open the same registration; only the first approval counts.
            $account = User::query()->whereKey($submission->user_id)->lockForUpdate()->first();
            $fresh = RegistrationSubmission::query()->whereKey($submission->id)->lockForUpdate()->first();

            if ($account === null || $fresh === null || $account->resident_id !== null || ! $fresh->isPending()) {
                return null;
            }

            $data = $fresh->data;
            $resident = new Resident(Arr::only($data, RegistrationSubmission::RESIDENT_FIELDS));
            $this->pregnancy->apply(
                $resident,
                (bool) ($data['is_pregnant'] ?? false),
                isset($data['pregnancy_expected_month']) && is_string($data['pregnancy_expected_month']) ? $data['pregnancy_expected_month'] : null,
                'self',
            );
            $resident->fill([
                'email' => $account->email,
                'barangay_id' => $fresh->barangay_id,
                'registered_at' => Carbon::now(),
                'profiled_by_user_id' => $staff->id,
                'profiled_at' => Carbon::now(),
            ]);
            $resident->save();
            $resident->assignOfficialId();

            $this->linkAccount($account, $resident);

            $fresh->update([
                'status' => RegistrationSubmission::STATUS_APPROVED,
                'resident_id' => $resident->id,
                'reviewed_by' => $staff->id,
                'reviewed_at' => Carbon::now(),
                'review_note' => null,
            ]);

            return $resident;
        });

        if ($resident === null) {
            return null;
        }

        // The resident claimed these themselves, so they wait as eligible unless checked now.
        $this->classifier->classify($resident);

        if ($verifyCodes !== []) {
            ResidentSector::query()
                ->where('resident_id', $resident->id)
                ->whereHas('sector', fn ($q) => $q->whereIn('code', $verifyCodes))
                ->update(['verified_at' => Carbon::now(), 'verified_by' => $staff->id]);
        }

        $this->duplicates->scan($resident);

        return $resident;
    }

    /**
     * Links a self-registered account to its resident record and verifies the account. Staff
     * checking the person (in person, or their ID online) is a stronger identity check than an
     * email link.
     */
    public function linkAccount(User $account, Resident $resident): void
    {
        $account->update([
            'resident_id' => $resident->id,
            'first_name' => $resident->first_name,
            'last_name' => $resident->last_name,
            'name' => $resident->full_name,
        ]);

        // email_verified_at is deliberately not mass-fillable, so it is set directly.
        if (! $account->hasVerifiedEmail()) {
            $account->forceFill(['email_verified_at' => now()])->save();
        }

        NotificationService::markRegistrationNotificationsComplete($account, $resident);
        NotificationService::notifyResidentProfileVerified($account, $resident);
    }
}
