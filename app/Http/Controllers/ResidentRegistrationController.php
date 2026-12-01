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
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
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
            ->whereNull('users.resident_id')
            ->whereNotNull('registration_id')
            ->leftJoin('registration_submissions as form', 'form.user_id', '=', 'users.id')
            ->with('barangay:id,name')
            ->when(! $user->isSuperAdmin(), fn ($query) => $query->where('users.barangay_id', $user->barangay_id))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->whereLike('name', "%{$search}%")
                        ->orWhereLike('email', "%{$search}%")
                        ->orWhereLike('registration_id', "%{$search}%")
                        ->orWhereLike('first_name', "%{$search}%")
                        ->orWhereLike('last_name', "%{$search}%");
                });
            })
            // Forms to review first (longest waiting on top), then ones sent back, then accounts
            // with no form yet, then the ones that were not accepted.
            ->orderByRaw("case form.status when 'pending' then 0 when 'returned' then 1 when 'rejected' then 3 else 2 end")
            ->orderBy('form.submitted_at')
            ->orderBy('users.created_at')
            ->select(['users.id', 'users.name', 'users.email', 'users.registration_id', 'users.barangay_id', 'users.email_verified_at', 'users.created_at', 'form.status as form_status', 'form.submitted_at as form_submitted_at'])
            ->paginate(20)
            ->withQueryString()
            ->through(fn (User $account) => [
                ...$account->only(['id', 'name', 'email', 'registration_id', 'email_verified_at', 'created_at']),
                'barangay' => $account->barangay?->only(['id', 'name']),
                'submission_status' => $account->getAttribute('form_status'),
                'submitted_at' => $account->getAttribute('form_submitted_at') !== null
                    ? Carbon::parse((string) $account->getAttribute('form_submitted_at'))->setTimezone('Asia/Manila')->format('M j, Y')
                    : null,
            ]);

        return Inertia::render('resident-registrations/index', [
            'registrations' => $registrations,
            'filters' => ['search' => $search],
        ]);
    }

    public function show(Request $request, User $registration, RegistrationMatcher $matcher): Response
    {
        $this->authorizePendingRegistration($request, $registration);

        $registration->load('barangay:id,name,psgc_code');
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
                'other_barangay' => $this->statedOtherBarangay($submission, $registration),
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
        $submission = $this->openSubmission($registration, [RegistrationSubmission::STATUS_PENDING]);

        $validated = $request->validated();

        // A second record for the same person is easy to make and hard to undo, so the reviewer
        // has to say it is someone else.
        $duplicates = $this->possibleDuplicates($submission, $request->user());

        if ($duplicates !== [] && ! $request->boolean('different_person')) {
            throw ValidationException::withMessages(['different_person' => 'Confirm this is a different person from the record shown above, or send the form back.']);
        }

        $unproven = array_values(array_diff(
            $validated['verify_sectors'] ?? [],
            collect($this->predictedTags($submission))->where('has_proof', true)->pluck('code')->all(),
            $validated['seen_in_person'] ?? [],
        ));

        if ($unproven !== []) {
            throw ValidationException::withMessages(['verify_sectors' => 'No proof was attached for a sector you ticked. Tick "I saw the proof in person" for it, or leave it as eligible.']);
        }

        $resident = $approval->approve($submission, $request->user(), $validated['verify_sectors'] ?? [], Arr::except($validated, ['verify_sectors', 'seen_in_person', 'different_person']));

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
            'seen_in_person' => implode(', ', array_intersect($validated['seen_in_person'] ?? [], $validated['verify_sectors'] ?? [])),
            'duplicate_note' => $duplicates !== [] ? 'Confirmed as a different person from '.$duplicates[0]['name'].'.' : null,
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
        // One not accepted by mistake can be opened again this way.
        $submission = $this->openSubmission($registration, [RegistrationSubmission::STATUS_PENDING, RegistrationSubmission::STATUS_REJECTED]);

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

    /**
     * Does not accept the form (someone else's details, a wrong barangay, spam). The account keeps
     * the reason and cannot send again; staff can still open it again or profile them in person.
     */
    public function reject(Request $request, User $registration): RedirectResponse
    {
        $this->authorizePendingRegistration($request, $registration);
        $submission = $this->openSubmission($registration, [RegistrationSubmission::STATUS_PENDING, RegistrationSubmission::STATUS_RETURNED]);

        $note = $request->validate([
            'note' => ['required', 'string', 'min:5', 'max:1000'],
        ], ['note.required' => 'Say why this registration is not accepted.'])['note'];

        $submission->update([
            'status' => RegistrationSubmission::STATUS_REJECTED,
            'review_note' => $note,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        AuditLogger::record('reject', 'registration_submissions', $submission->id, null, [
            'name' => $registration->name,
            'note' => $note,
        ]);

        return redirect()
            ->route('resident-registrations.index')
            ->with('success', "{$registration->name}'s registration was not accepted.");
    }

    /**
     * @param  array<int, string>  $statuses
     */
    private function openSubmission(User $registration, array $statuses): RegistrationSubmission
    {
        $submission = $registration->registrationSubmission;
        abort_unless($submission !== null && in_array($submission->status, $statuses, true), 422, 'There is no registration form waiting for review.');

        return $submission;
    }

    /** The barangay they say they live in, when it is not the one they signed up with. */
    private function statedOtherBarangay(RegistrationSubmission $submission, User $registration): ?string
    {
        $stated = $submission->data['address_barangay_code'] ?? null;
        $own = $registration->barangay?->getAttribute('psgc_code');

        return is_string($stated) && $stated !== '' && $own && $stated !== $own
            ? (string) ($submission->data['address'] ?? 'another barangay')
            : null;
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
        $philsys = Resident::philsysDigits(is_scalar($data['philsys_card_no'] ?? null) ? (string) $data['philsys_card_no'] : null);
        $first = is_scalar($data['first_name'] ?? null) ? (string) $data['first_name'] : '';
        $last = is_scalar($data['last_name'] ?? null) ? (string) $data['last_name'] : '';
        $birth = $data['date_of_birth'] ?? null;
        $byName = trim($first) !== '' && trim($last) !== '' && is_string($birth);

        // With nothing to match on, an empty condition would match everyone.
        if ($philsys === null && ! $byName) {
            return [];
        }

        return Resident::query()
            ->with('barangay:id,name')
            ->where(function ($query) use ($philsys, $birth, $byName) {
                $query->when($philsys !== null, fn ($q) => $q->orWhere(fn ($inner) => $inner->withPhilsys((string) $philsys)))
                    ->when($byName, fn ($q) => $q->orWhereDate('date_of_birth', $birth));
            })
            ->get()
            // Everyone born that day was fetched: the names are compared here, accents and all.
            ->filter(fn (Resident $resident) => ($philsys !== null && Resident::philsysDigits($resident->philsys_card_no) === $philsys)
                || ($byName && $resident->hasSameNameAs($first, $last)))
            ->take(5)
            ->values()
            ->map(fn (Resident $resident) => [
                'name' => $resident->full_name,
                'resident_id' => Resident::formatOfficialId($resident->resident_id),
                'barangay' => $resident->barangay?->getAttribute('name'),
                'url' => $viewer->isSuperAdmin() || $resident->barangay_id === $viewer->barangay_id ? route('residents.show', $resident) : null,
                'reason' => $philsys !== null && Resident::philsysDigits($resident->philsys_card_no) === $philsys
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
