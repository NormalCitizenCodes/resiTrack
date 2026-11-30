<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApproveRegistrationRequest;
use App\Models\BarangayZone;
use App\Models\RegistrationDocument;
use App\Models\RegistrationSubmission;
use App\Models\Resident;
use App\Models\User;
use App\Models\VulnerabilitySector;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\PregnancyStatus;
use App\Services\RegistrationApproval;
use App\Services\RegistrationMatcher;
use App\Services\SectorClassificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Self-registered resident accounts waiting to become resident records. The resident sends
 * their RBI form and proof online; the secretary or a BHW of their barangay reviews it here
 * and approves it (creating the record) or sends it back with a note. Profiling in person
 * stays available for anyone who cannot do it online. The super admin can look, not act.
 */
class ResidentRegistrationController extends Controller
{
    /** The document that proves each sector. Age and schooling sectors are proven by the valid ID. */
    private const PROOF_FOR_SECTOR = [
        'SENIOR' => 'valid_id',
        'OSY' => 'valid_id',
        'PWD' => 'pwd_id',
        'SOLO_PARENT' => 'solo_parent_id',
        'PREGNANT' => 'prenatal_record',
    ];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = $request->string('search')->trim()->value();

        $registrations = User::query()
            ->where('role', User::ROLE_RESIDENT)
            ->whereNull('resident_id')
            ->whereNotNull('registration_id')
            ->with(['barangay:id,name', 'registrationSubmission:id,user_id,status,submitted_at'])
            ->when(! $user->isSuperAdmin(), fn ($query) => $query->where('barangay_id', $user->barangay_id))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->whereLike('name', "%{$search}%")
                        ->orWhereLike('email', "%{$search}%")
                        ->orWhereLike('registration_id', "%{$search}%")
                        ->orWhereLike('first_name', "%{$search}%")
                        ->orWhereLike('last_name', "%{$search}%");
                });
            })
            ->orderBy('created_at')
            ->get(['id', 'name', 'email', 'registration_id', 'barangay_id', 'email_verified_at', 'created_at'])
            // Forms waiting for review first, then ones sent back, then accounts with no form yet.
            ->sortBy(fn (User $account) => match ($account->registrationSubmission?->status) {
                RegistrationSubmission::STATUS_PENDING => 0,
                RegistrationSubmission::STATUS_RETURNED => 1,
                default => 2,
            })
            ->values()
            ->map(fn (User $account) => [
                ...$account->only(['id', 'name', 'email', 'registration_id', 'email_verified_at', 'created_at']),
                'barangay' => $account->barangay?->only(['id', 'name']),
                'submission_status' => $account->registrationSubmission?->status,
                'submitted_at' => $account->registrationSubmission?->submitted_at?->copy()->setTimezone('Asia/Manila')->format('M j, Y'),
            ]);

        return Inertia::render('resident-registrations/index', [
            'registrations' => $registrations,
            'filters' => ['search' => $search],
        ]);
    }

    public function show(Request $request, User $registration, RegistrationMatcher $matcher): Response
    {
        $this->authorizePendingRegistration($request, $registration);

        $registration->load('barangay:id,name');
        $submission = $registration->registrationSubmission()->with(['documents', 'reviewer:id,name'])->first();
        $viewer = $request->user();

        return Inertia::render('resident-registrations/show', [
            'registration' => $registration,
            'emailVerified' => $registration->hasVerifiedEmail(),
            // Reviewing is a write; the super admin is read-only for resident accounts.
            'canVerify' => ! $viewer->isSuperAdmin(),
            'submission' => $submission ? [
                'id' => $submission->id,
                'status' => $submission->status,
                'data' => $submission->data,
                'review_note' => $submission->review_note,
                'reviewed_by' => $submission->reviewer?->name,
                'submitted_at' => $submission->submitted_at?->copy()->setTimezone('Asia/Manila')->format('F j, Y g:i A'),
                'documents' => $submission->documents->map(fn (RegistrationDocument $document) => [
                    'id' => $document->id,
                    'type' => $document->type,
                    'label' => $document->label(),
                    'original_name' => $document->original_name,
                    'is_image' => str_starts_with($document->mime_type, 'image/'),
                    'size' => $document->size,
                    // Staff of the barangay only: the super admin has no desk and sees no IDs.
                    'url' => $viewer->isSuperAdmin() ? null : route('registration-documents.show', $document),
                ])->values(),
                'tags' => $this->predictedTags($submission),
                'possible_duplicates' => $this->possibleDuplicates($submission, $viewer),
                'zone' => BarangayZone::query()->whereKey($submission->data['household_zone_id'] ?? null)->value('zone_name'),
                // Only for whoever can act on it: these are other people's households and names.
                'matches' => $submission->isPending() && ! $viewer->isSuperAdmin() ? $matcher->for($submission) : null,
            ] : null,
        ]);
    }

    /**
     * Approves the form: the resident record is created from it and linked to the account.
     * The sector tags it earns start as eligible, except those the reviewer ticked after
     * checking their proof.
     */
    public function approve(ApproveRegistrationRequest $request, User $registration, RegistrationApproval $approval): RedirectResponse
    {
        $this->authorizePendingRegistration($request, $registration);
        $submission = $this->pendingSubmission($registration);

        $validated = $request->validated();

        $resident = $approval->approve($submission, $request->user(), $validated['verify_sectors'] ?? [], Arr::except($validated, ['verify_sectors']));

        if ($resident === null) {
            $linked = $registration->fresh()?->resident_id;

            return $linked
                ? redirect()->route('residents.show', $linked)->with('success', "{$registration->name} has already been registered by another staff member.")
                : redirect()->route('resident-registrations.index')->with('error', 'This registration is no longer waiting for review.');
        }

        AuditLogger::record('approve', 'registration_submissions', $submission->id, null, [
            'name' => $resident->full_name,
            'resident_id' => $resident->id,
            'verified_sectors' => implode(', ', $validated['verify_sectors'] ?? []),
        ]);
        AuditLogger::record('create', 'residents', $resident->id, null, ['name' => $resident->full_name]);

        return redirect()
            ->route('residents.show', $resident)
            ->with('success', "{$resident->full_name}'s registration was approved. Resident ID ".Resident::formatOfficialId($resident->resident_id).'.');
    }

    /** Sends the form back with a note saying what to fix; the resident edits and sends it again. */
    public function returnForChanges(Request $request, User $registration): RedirectResponse
    {
        $this->authorizePendingRegistration($request, $registration);
        $submission = $this->pendingSubmission($registration);

        $note = $request->validate([
            'note' => ['required', 'string', 'min:5', 'max:1000'],
        ], ['note.required' => 'Say what the resident needs to fix.'])['note'];

        $submission->update([
            'status' => RegistrationSubmission::STATUS_RETURNED,
            'review_note' => $note,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        NotificationService::notifyRegistrationReturned($registration, $note);
        AuditLogger::record('return', 'registration_submissions', $submission->id, null, [
            'name' => $registration->name,
            'note' => $note,
        ]);

        return redirect()
            ->route('resident-registrations.index')
            ->with('success', "{$registration->name}'s form was sent back with your note.");
    }

    private function pendingSubmission(User $registration): RegistrationSubmission
    {
        $submission = $registration->registrationSubmission;
        abort_unless($submission !== null && $submission->isPending(), 422, 'There is no registration form waiting for review.');

        return $submission;
    }

    /**
     * The sector tags the form would earn, worked out on an unsaved copy of the record, with
     * whether the proof for each was attached.
     *
     * @return array<int, array{code: string, sector_name: string, short_name: string, has_proof: bool}>
     */
    private function predictedTags(RegistrationSubmission $submission): array
    {
        $data = $submission->data;
        $preview = new Resident(Arr::only($data, RegistrationSubmission::RESIDENT_FIELDS));
        app(PregnancyStatus::class)->apply(
            $preview,
            (bool) ($data['is_pregnant'] ?? false),
            isset($data['pregnancy_expected_month']) && is_string($data['pregnancy_expected_month']) ? $data['pregnancy_expected_month'] : null,
            'self',
        );

        $types = $submission->documents->pluck('type')->all();

        return app(SectorClassificationService::class)->matchingSectors($preview)
            ->map(fn (VulnerabilitySector $sector) => [
                'code' => $sector->code,
                'sector_name' => $sector->sector_name,
                'short_name' => $sector->shortName(),
                'has_proof' => in_array(self::PROOF_FOR_SECTOR[$sector->code] ?? null, $types, true),
            ])
            ->values()
            ->all();
    }

    /**
     * Existing records that look like the same person (the PhilSys number, or the same name and
     * birth date), in any barangay, so staff link instead of creating a second record. One from
     * another barangay is named but not linked: the viewer could not open it.
     *
     * @return array<int, array{name: string, resident_id: string|null, barangay: string|null, url: string|null, reason: string}>
     */
    private function possibleDuplicates(RegistrationSubmission $submission, User $viewer): array
    {
        $data = $submission->data;
        $philsys = preg_replace('/\D/', '', (string) ($data['philsys_card_no'] ?? '')) ?: null;
        $first = strtolower(trim((string) ($data['first_name'] ?? '')));
        $last = strtolower(trim((string) ($data['last_name'] ?? '')));
        $birth = $data['date_of_birth'] ?? null;
        $byName = $first !== '' && $last !== '' && is_string($birth);

        // With nothing to match on, an empty condition would match everyone.
        if ($philsys === null && ! $byName) {
            return [];
        }

        return Resident::query()
            ->with('barangay:id,name')
            ->where(function ($query) use ($philsys, $first, $last, $birth, $byName) {
                $query->when($philsys !== null, fn ($q) => $q->orWhereRaw("replace(replace(coalesce(philsys_card_no, ''), '-', ''), ' ', '') = ?", [$philsys]))
                    ->when($byName, fn ($q) => $q->orWhere(fn ($inner) => $inner
                        ->whereRaw('lower(first_name) = ?', [$first])
                        ->whereRaw('lower(last_name) = ?', [$last])
                        ->whereDate('date_of_birth', $birth)));
            })
            ->limit(5)
            ->get()
            ->map(fn (Resident $resident) => [
                'name' => $resident->full_name,
                'resident_id' => Resident::formatOfficialId($resident->resident_id),
                'barangay' => $resident->barangay?->getAttribute('name'),
                'url' => $viewer->isSuperAdmin() || $resident->barangay_id === $viewer->barangay_id ? route('residents.show', $resident) : null,
                'reason' => $philsys !== null && preg_replace('/\D/', '', (string) $resident->philsys_card_no) === $philsys
                    ? 'Same PhilSys number'
                    : 'Same name and birth date',
            ])
            ->all();
    }

    private function authorizePendingRegistration(Request $request, User $registration): void
    {
        abort_unless($registration->isPendingProfiling(), 404);

        $user = $request->user();

        if (! $user->isSuperAdmin() && $registration->barangay_id !== $user->barangay_id) {
            abort(403, 'This registration belongs to another barangay.');
        }
    }
}
