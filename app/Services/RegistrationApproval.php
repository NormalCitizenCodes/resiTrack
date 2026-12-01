<?php

namespace App\Services;

use App\Models\Household;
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
     * The household and family are the ones the reviewer picked (ApproveRegistrationRequest checked
     * they are this barangay's), never what the resident typed.
     *
     * @param  array<int, string>  $verifyCodes
     * @param  array<string, mixed>  $links
     * @return Resident|null null when the registration was already handled (another staff
     *                       member approved it first, or it is no longer waiting)
     */
    public function approve(RegistrationSubmission $submission, User $staff, array $verifyCodes = [], array $links = []): ?Resident
    {
        $resident = DB::transaction(function () use ($submission, $staff, $links) {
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
                ...Arr::only($links, ['mother_resident_id', 'father_resident_id', 'guardian_resident_id']),
            ]);

            $household = $this->household($fresh, $links);
            $resident->fill(['household_id' => $household?->id]);
            $resident->save();
            $resident->assignOfficialId();

            if ($household !== null) {
                $this->recordHousehold($household, $resident, (bool) ($links['set_household_head'] ?? false));
            }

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
     * The household the reviewer chose, or a new one made from the form's own address.
     *
     * @param  array<string, mixed>  $links
     */
    private function household(RegistrationSubmission $submission, array $links): ?Household
    {
        $action = $links['household_action'] ?? null;

        if ($action === 'existing') {
            return Household::query()->where('barangay_id', $submission->barangay_id)->findOrFail((int) $links['household_id']);
        }

        if ($action !== 'create') {
            return null;
        }

        $household = new Household(Arr::only($submission->data, [
            'address', 'address_region_code', 'address_province_code', 'address_city_code',
            'address_barangay_code', 'address_street', 'address_zip',
        ]));
        $household->fill([
            'barangay_id' => $submission->barangay_id,
            'zone_id' => $submission->data['household_zone_id'] ?? null,
            'member_count' => $submission->data['household_member_count'] ?? null,
            'household_number' => $links['new_household_number'] ?? null,
            // Checked by staff on the household form, never taken from what a resident says.
            'is_4ps_beneficiary' => false,
        ]);
        $household->save();
        $household->assignPublicId();

        return $household;
    }

    private function recordHousehold(Household $household, Resident $resident, bool $setHead): void
    {
        $number = $household->getAttribute('household_number') ?? $household->getAttribute('household_id');

        if ($household->wasRecentlyCreated) {
            AuditLogger::record('create', 'households', $household->id, null, ['household_number' => $number]);
        }

        $changed = "{$resident->full_name} added as a member";

        // A just-created resident has not read its database defaults (is_active) back yet.
        if ($setHead && Household::canLead($resident->refresh(), $household)) {
            $household->update(['leader_resident_id' => $resident->id]);
            $changed .= ' and set as household head';
        }

        AuditLogger::record('update', 'households', $household->id, null, ['household_number' => $number, 'changed' => $changed]);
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

        // Profiled in person while their online form still waited: that form is settled too, so it
        // leaves the queue and its documents are deleted on schedule.
        $account->registrationSubmission()
            ->where('status', '!=', RegistrationSubmission::STATUS_APPROVED)
            ->get()
            ->each(fn (RegistrationSubmission $form) => $form->update([
                'status' => RegistrationSubmission::STATUS_APPROVED,
                'resident_id' => $resident->id,
                'reviewed_by' => $resident->profiled_by_user_id,
                'reviewed_at' => Carbon::now(),
                'review_note' => null,
            ]));

        NotificationService::markRegistrationNotificationsComplete($account, $resident);
        NotificationService::notifyResidentProfileVerified($account, $resident);
    }
}
