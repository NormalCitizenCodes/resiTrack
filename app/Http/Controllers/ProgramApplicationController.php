<?php

namespace App\Http\Controllers;

use App\Models\Beneficiary;
use App\Models\Program;
use App\Models\ProgramApplication;
use App\Models\Resident;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BeneficiaryService;
use App\Services\NotificationService;
use App\Services\ProgramEligibilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProgramApplicationController extends Controller
{
    /** The optional message an applicant can attach, and change while the application is pending. */
    private const NOTES_RULES = ['notes' => ['nullable', 'string', 'max:500']];

    public function __construct(
        private readonly ProgramEligibilityService $eligibility,
        private readonly BeneficiaryService $beneficiaries,
    ) {}

    /**
     * Apply to a program - a resident for themselves, or barangay staff endorsing
     * a resident from their barangay.
     */
    public function store(Request $request, Program $program): RedirectResponse
    {
        $user = $request->user();

        $resident = $this->resolveApplicant($request, $user);

        if (! $resident) {
            return back()->with('error', 'No resident record is linked to this application.');
        }

        if (! $resident->is_active) {
            return back()->with('error', 'This resident record is not active, so it cannot apply to programs.');
        }

        if ($closed = $program->closedReason()) {
            return back()->with('error', $closed);
        }

        $earlier = $program->applications()->where('resident_id', $resident->id)->first();

        if ($earlier !== null && $earlier->status !== ProgramApplication::STATUS_REMOVED) {
            return back()->with('error', "{$resident->full_name} has already applied to this program.");
        }

        if (! $this->eligibility->residentQualifies($program, $resident->load('sectors'))) {
            return back()->with('error', "{$resident->full_name} does not belong to a sector targeted by this program.");
        }

        // Someone taken off the program applies again on the same row.
        $application = ProgramApplication::updateOrCreate([
            'program_id' => $program->id,
            'resident_id' => $resident->id,
        ], [
            'status' => ProgramApplication::STATUS_PENDING,
            'notes' => $request->validate(self::NOTES_RULES)['notes'] ?? null,
            'applied_at' => Carbon::now(),
        ]);

        AuditLogger::record('apply', 'program_applications', $application->id, null, [
            'program' => $program->title,
            'resident' => $resident->full_name,
        ]);
        NotificationService::notifyNewApplication($program, $resident);

        return back()->with('success', "Application submitted for {$resident->full_name}.");
    }

    /**
     * Agency review: approve (create beneficiary, fill a slot) or reject.
     */
    public function update(Request $request, ProgramApplication $application): RedirectResponse
    {
        $user = $request->user();
        $program = $application->program;

        abort_unless($program->isManagedBy($user), 403, 'You can only review applications for your own programs.');
        abort_unless(
            $user->isSuperAdmin() || $user->barangay_id === null || $application->resident?->barangay_id === $user->barangay_id,
            403,
            'This applicant is outside your barangay.',
        );

        $validated = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
        ]);

        $approve = $validated['status'] === 'approved';
        $problem = $approve ? $this->beneficiaries->approve($application, $user) : $this->beneficiaries->reject($application);

        if ($problem !== null) {
            return back()->with('error', $problem);
        }

        AuditLogger::record($approve ? 'approve' : 'reject', 'program_applications', $application->id, null, [
            'program' => $program->title,
        ]);
        NotificationService::notifyApplicationOutcome($application->resident_id, $program->title, $validated['status']);

        return back()->with('success', $approve ? 'Application approved and added to beneficiaries.' : 'Application rejected.');
    }

    /**
     * A consolidated queue for an agency to review applications across every
     * program it owns, instead of opening each program's page one at a time.
     */
    public function review(Request $request): Response
    {
        $user = $request->user();
        $status = $request->string('status')->value() ?: 'pending';

        $applications = ProgramApplication::query()
            ->whereHas('program', fn ($q) => $q
                ->when(! $user->isSuperAdmin(), fn ($q) => $q
                    ->where('agency_id', $user->agency_id)
                    ->when($user->barangay_id !== null, fn ($q) => $q
                        ->where(fn ($inner) => $inner->whereNull('barangay_id')->orWhere('barangay_id', $user->barangay_id)))))
            ->tap(fn ($q) => Program::limitToBarangayOf($q, $user))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->with([
                'program:id,title,agency_id,barangay_id',
                'resident:id,first_name,last_name,middle_name,barangay_id',
                'resident.barangay:id,name',
            ])
            ->latest('applied_at')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('programs/applications-review', [
            'applications' => $applications,
            'filters' => ['status' => $status],
        ]);
    }

    /**
     * A resident's own applications across all programs.
     */
    public function mine(Request $request): Response
    {
        $user = $request->user();

        $applications = ProgramApplication::query()
            ->when($user->resident_id, fn ($q) => $q->where('resident_id', $user->resident_id), fn ($q) => $q->whereRaw('1 = 0'))
            ->with(['program:id,title,status,agency_id', 'program.agency:id,agency_name,agency_type'])
            ->latest('applied_at')
            ->get();

        return Inertia::render('programs/my-applications', [
            'applications' => $applications,
            'hasResidentRecord' => $user->resident_id !== null,
        ]);
    }

    /**
     * A resident edits the message on their own application. Only while it is still waiting
     * for review - once the agency has decided, the application is no longer theirs to change.
     */
    public function updateMine(Request $request, ProgramApplication $application): RedirectResponse
    {
        if ($error = $this->cannotChange($request, $application)) {
            return back()->with('error', $error);
        }

        $validated = $request->validate(self::NOTES_RULES);
        $application->update(['notes' => filled($validated['notes'] ?? null) ? trim($validated['notes']) : null]);

        AuditLogger::record('update', 'program_applications', $application->id, null, [
            'program' => $application->program->title,
        ]);

        return back()->with('success', 'Your application was updated.');
    }

    /**
     * A resident withdraws their own pending application. It is removed (the audit log keeps the
     * record), so they are free to apply again while the program is open.
     */
    public function cancel(Request $request, ProgramApplication $application): RedirectResponse
    {
        if ($error = $this->cannotChange($request, $application)) {
            return back()->with('error', $error);
        }

        $title = $application->program->title;

        // Only while it is still pending: the agency may be approving it at this very moment.
        if (ProgramApplication::query()->whereKey($application->id)->where('status', ProgramApplication::STATUS_PENDING)->delete() === 0) {
            return back()->with('error', 'Only an application that is still waiting for review can be changed.');
        }

        AuditLogger::record('cancel', 'program_applications', $application->id, null, ['program' => $title]);

        return back()->with('success', "Your application to \"{$title}\" was cancelled.");
    }

    /**
     * Why this resident cannot change the application, or null when they can: it has to be their
     * own, and still pending.
     */
    private function cannotChange(Request $request, ProgramApplication $application): ?string
    {
        abort_unless($application->resident_id === $request->user()->resident_id, 403, 'This is not your application.');

        return $application->status === 'pending'
            ? null
            : 'Only an application that is still waiting for review can be changed.';
    }

    /**
     * Determine which resident the application is for and enforce barangay scope.
     */
    private function resolveApplicant(Request $request, User $user): ?Resident
    {
        // Resident applying for themselves.
        if ($user->role === 'resident') {
            return $user->resident_id ? Resident::query()->whereKey($user->resident_id)->first() : null;
        }

        // Only barangay staff endorse, and only residents of their own barangay. An agency or the
        // super admin must never apply for someone (the answers would also name residents by ID).
        abort_unless($user->hasRole(User::ROLE_BARANGAY_ADMIN, User::ROLE_BHW), 403, 'Only the resident or their barangay can apply.');

        $validated = $request->validate([
            'resident_id' => ['required', 'integer', 'exists:residents,id'],
        ]);

        $resident = Resident::query()->whereKey((int) $validated['resident_id'])->firstOrFail();

        if ($resident->barangay_id !== $user->barangay_id) {
            abort(403, 'You can only endorse residents from your own barangay.');
        }

        return $resident;
    }
}
