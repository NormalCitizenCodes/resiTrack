<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProgramRequest;
use App\Models\Barangay;
use App\Models\Program;
use App\Models\ProgramApplication;
use App\Models\ProgramSchedule;
use App\Models\Resident;
use App\Models\VulnerabilitySector;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\ProgramEligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProgramController extends Controller
{
    public function __construct(private readonly ProgramEligibilityService $eligibility) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        $isManaging = $user?->hasRole('partner_agency', 'super_admin') ?? false;

        $programs = Program::query()
            ->with(['agency:id,agency_name,agency_type', 'barangay:id,name', 'sectors:id,code,sector_name'])
            ->withCount([
                'applications',
                'applications as pending_applications_count' => fn ($q) => $q->where('status', 'pending'),
                'beneficiaries',
            ])
            // Agencies manage only their own programs; everyone else sees active ones.
            ->when($user?->role === 'partner_agency', fn ($q) => $q
                ->where('agency_id', $user->agency_id)
                ->where(fn ($inner) => $inner->whereNull('barangay_id')->orWhere('barangay_id', $user->barangay_id)))
            ->when(! $isManaging, function ($q) use ($user) {
                $q->where('status', 'active')
                    // Browsing residents/staff only see programs open to their own
                    // barangay, or city-wide ones (barangay_id null).
                    ->when($user?->barangay_id, function ($q) use ($user) {
                        $q->where(fn ($inner) => $inner->whereNull('barangay_id')->orWhere('barangay_id', $user->barangay_id));
                    });
            })
            ->when($request->string('search')->trim()->value(), function ($q, $search) {
                $q->where(fn ($inner) => $inner
                    ->whereLike('title', "%{$search}%")
                    ->orWhereLike('description', "%{$search}%"));
            })
            ->when($request->string('sector')->value(), fn ($q, $sector) => $q->whereHas('sectors', fn ($s) => $s->where('code', $sector)))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        // A resident sees which programs they qualify for and which they already applied to.
        if ($user?->role === 'resident') {
            $resident = $user->resident_id ? Resident::with('sectors:id,code,sector_name')->find($user->resident_id) : null;
            $applied = $resident
                ? $resident->programApplications()->whereIn('program_id', $programs->pluck('id'))->pluck('status', 'program_id')
                : collect();

            $programs->through(fn (Program $program) => $program
                ->setAttribute('is_eligible', $resident !== null && $this->eligibility->residentQualifies($program, $resident))
                ->setAttribute('my_application_status', $applied->get($program->id) === ProgramApplication::STATUS_REMOVED ? null : $applied->get($program->id)));
        }

        return Inertia::render('programs/index', [
            'programs' => $programs,
            'canManage' => $isManaging,
            'viewerRole' => $user?->role,
            'sectors' => VulnerabilitySector::orderBy('id')->get(['id', 'code', 'sector_name']),
            'filters' => $request->only(['search', 'sector']),
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('programs/create', [
            'sectors' => VulnerabilitySector::orderBy('id')->get(['id', 'code', 'sector_name']),
            'barangays' => $user->isSuperAdmin()
                || ($user->role === 'partner_agency' && $user->barangay_id === null)
                ? Barangay::orderBy('name')->get(['id', 'name'])
                : Barangay::whereKey($user->barangay_id)->get(['id', 'name']),
        ]);
    }

    /**
     * "About how many residents would this program reach?", asked while the agency picks sectors and
     * a barangay, before anything is published. An agency tied to one barangay is always sized
     * against that barangay, whatever the request says.
     */
    public function eligibilityPreview(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'sector_ids' => ['nullable', 'array'],
            'sector_ids.*' => ['integer', 'exists:vulnerability_sectors,id'],
            'barangay_id' => ['nullable', 'integer', 'exists:barangays,id'],
        ]);

        $barangayId = $user->barangay_id !== null && ! $user->isSuperAdmin()
            ? (int) $user->barangay_id
            : (isset($validated['barangay_id']) ? (int) $validated['barangay_id'] : null);

        return response()->json($this->eligibility->preview(
            array_map('intval', $validated['sector_ids'] ?? []),
            $barangayId,
        ));
    }

    public function store(StoreProgramRequest $request): RedirectResponse
    {
        $user = $request->user();

        $program = new Program($request->safe()->except('sector_ids'));
        $program->agency_id = $user->agency_id;
        $program->posted_by = $user->id;
        $program->save();
        $program->sectors()->sync($request->input('sector_ids', []));
        AuditLogger::record('create', 'programs', $program->id, null, ['title' => $program->title]);

        // Notify residents whose vulnerability sectors match the new program.
        if ($program->status === 'active') {
            NotificationService::notifyProgramMatch($program->load('sectors'));
        }

        return redirect()
            ->route('programs.show', $program)
            ->with('success', "Program \"{$program->title}\" published.");
    }

    public function show(Request $request, Program $program): Response
    {
        $user = $request->user();
        abort_unless($program->isVisibleTo($user), 404);
        $program->load(['agency:id,agency_name,agency_type', 'barangay:id,name', 'sectors:id,code,sector_name']);

        $isOwner = $program->isManagedBy($user);

        $props = [
            'program' => $program,
            'isOwner' => $isOwner,
            'viewerRole' => $user?->role,
            'closedReason' => $program->closedReason(),
        ];

        // Agency owner: see all applications + beneficiaries to review.
        if ($isOwner) {
            $props['applications'] = Program::limitToBarangayOf($program->applications()->getQuery(), $user)
                ->with(['resident:id,first_name,last_name,middle_name,barangay_id', 'resident.barangay:id,name'])
                ->latest('applied_at')
                ->get();
            $props['beneficiaries'] = Program::limitToBarangayOf($program->beneficiaries()->getQuery(), $user)
                ->with('resident:id,first_name,last_name,middle_name')
                ->latest('date_added')
                ->get();
            $props['schedules'] = $program->schedules()->get()->map(fn (ProgramSchedule $s) => $this->scheduleData($s))->all();

            // Who came to claim, so the agency can see who has and who has not. Only the owning agency records them.
            $props['canRecordClaims'] = $user->role === 'partner_agency';
            $props['today'] = today()->toDateString();
            $props['claims'] = Program::limitToBarangayOf($program->claims()->getQuery(), $user)
                ->with('recorder:id,name')
                ->latest('claimed_at')
                ->get()
                ->map(fn ($claim) => [
                    'id' => $claim->id,
                    'resident_id' => $claim->resident_id,
                    'schedule_id' => $claim->schedule_id,
                    'claimed_at' => $claim->claimed_at->format('Y-m-d\TH:i'),
                    'recorded_by' => $claim->recorder?->getAttribute('name'),
                ])
                ->all();
        }

        // Barangay staff: eligible residents in their barangay + endorsements so far.
        if ($user?->isBarangayStaff() && $user->barangay_id) {
            $props['eligibleResidents'] = $this->eligibility->eligibleResidents($program, $user->barangay_id);
            $props['barangayApplications'] = $program->applications()
                ->whereHas('resident', fn ($r) => $r->where('barangay_id', $user->barangay_id))
                ->with('resident:id,first_name,last_name,middle_name')
                ->get();
        }

        // Resident: their own application to this program, if any.
        if ($user?->role === 'resident' && $user->resident_id) {
            $props['myApplication'] = $program->applications()
                ->where('resident_id', $user->resident_id)
                ->first();
            $props['isEligible'] = $user->resident
                ? $this->eligibility->residentQualifies($program, $user->resident->load('sectors'))
                : false;

            // Claim dates are only for the people who will actually claim.
            $isBeneficiary = $program->beneficiaries()
                ->where('resident_id', $user->resident_id)
                ->where('status', 'active')
                ->exists();
            $props['schedules'] = $isBeneficiary
                ? $program->schedules()->where('starts_at', '>=', ProgramSchedule::startOfToday())->get()->map(fn (ProgramSchedule $s) => $this->scheduleData($s))->all()
                : [];
            $props['myClaims'] = $program->claims()
                ->where('resident_id', $user->resident_id)
                ->latest('claimed_at')
                ->get()
                // The Manila day as a plain date; the page formats it.
                ->map(fn ($claim) => ['id' => $claim->id, 'claimed_on' => $claim->claimed_at->copy()->setTimezone('Asia/Manila')->toDateString()])
                ->all();
        }

        return Inertia::render('programs/show', $props);
    }

    public function edit(Request $request, Program $program): Response
    {
        $this->authorizeOwner($request, $program);

        return Inertia::render('programs/edit', [
            'program' => $program->load('sectors:id'),
            'sectors' => VulnerabilitySector::orderBy('id')->get(['id', 'code', 'sector_name']),
            'barangays' => Barangay::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(StoreProgramRequest $request, Program $program): RedirectResponse
    {
        $this->authorizeOwner($request, $program);

        // Read again under a lock: an approval may be filling a slot right now.
        DB::transaction(function () use ($request, $program): void {
            $filled = (int) Program::query()->whereKey($program->id)->lockForUpdate()->value('slots_filled');
            $slots = $request->integer('slots_available');

            if ($slots > 0 && $slots < $filled) {
                throw ValidationException::withMessages(['slots_available' => "{$filled} slots are already filled, so the limit cannot be lower than {$filled}."]);
            }

            $program->update($request->safe()->except('sector_ids'));
        });
        $program->sectors()->sync($request->input('sector_ids', []));
        AuditLogger::record('update', 'programs', $program->id, null, ['title' => $program->title]);

        return redirect()
            ->route('programs.show', $program)
            ->with('success', "Program \"{$program->title}\" updated.");
    }

    public function destroy(Request $request, Program $program): RedirectResponse
    {
        $this->authorizeOwner($request, $program);
        $title = $program->title;

        // Who was given something is a record the barangay and the agency must keep, so a program
        // anyone ever benefited from is closed instead of deleted.
        if ($program->beneficiaries()->exists() || $program->claims()->exists()) {
            $program->update(['status' => 'inactive']);
            AuditLogger::record('archive', 'programs', $program->id, null, ['title' => $title]);

            return redirect()
                ->route('programs.show', $program)
                ->with('success', "\"{$title}\" was closed instead of deleted, because it has beneficiaries whose records must be kept.");
        }

        AuditLogger::record('delete', 'programs', $program->id, ['title' => $title]);
        $program->delete();

        return redirect()
            ->route('programs.index')
            ->with('success', "Program \"{$title}\" deleted.");
    }

    /**
     * Only the owning agency (or a super admin) may manage a program.
     */
    private function authorizeOwner(Request $request, Program $program): void
    {
        abort_unless($program->isManagedBy($request->user()), 403, 'You can only manage your own agency\'s programs.');
    }

    /**
     * Times are wall-clock times at the venue, sent without a zone so the
     * browser prints exactly what the agency typed.
     *
     * @return array<string, mixed>
     */
    public static function scheduleData(ProgramSchedule $schedule): array
    {
        return [
            'id' => $schedule->id,
            'program_id' => $schedule->program_id,
            'title' => $schedule->title,
            'starts_at' => $schedule->starts_at->format('Y-m-d\TH:i'),
            'location' => $schedule->location,
            'what_to_bring' => $schedule->what_to_bring,
            'notes' => $schedule->notes,
        ];
    }
}
