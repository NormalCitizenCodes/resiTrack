<?php

namespace App\Http\Controllers;

use App\Models\Beneficiary;
use App\Models\Program;
use App\Models\User;
use App\Services\BeneficiaryService;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BeneficiaryController extends Controller
{
    /**
     * A read-only roster of residents accepted into any of the agency's
     * programs, so an agency doesn't have to open each program's page to
     * compile its own list for reporting.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $programs = Program::query()
            ->when(! $user->isSuperAdmin(), fn ($q) => $q
                ->where('agency_id', $user->agency_id)
                ->when($user->barangay_id !== null, fn ($q) => $q
                    ->where(fn ($inner) => $inner->whereNull('barangay_id')->orWhere('barangay_id', $user->barangay_id))))
            ->orderBy('title')
            ->get(['id', 'title']);

        $beneficiaries = Beneficiary::query()
            ->whereIn('program_id', $programs->pluck('id'))
            ->tap(fn ($q) => Program::limitToBarangayOf($q, $user))
            ->when($request->string('program_id')->value(), fn ($q, $programId) => $q->where('program_id', $programId))
            ->with([
                'program:id,title',
                'resident:id,first_name,last_name,middle_name,barangay_id',
                'resident.barangay:id,name',
            ])
            ->latest('date_added')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('beneficiaries/index', [
            'beneficiaries' => $beneficiaries,
            'programs' => $programs,
            'filters' => $request->only(['program_id']),
        ]);
    }

    /**
     * Takes a resident off a program. A reason is required: the resident is told, and it stays in
     * the Activity Log.
     */
    public function destroy(Request $request, Program $program, Beneficiary $beneficiary, BeneficiaryService $beneficiaries): RedirectResponse
    {
        $user = $request->user();

        abort_unless($beneficiary->program_id === $program->id, 404);
        abort_unless($program->isManagedBy($user), 403, 'You can only manage your own agency\'s programs.');
        abort_unless($user->isSuperAdmin() || $user->barangay_id === null || $beneficiary->resident?->barangay_id === $user->barangay_id, 403, 'This resident is outside your barangay.');

        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], ['reason.required' => 'Say why they are being removed.'])['reason'];

        if (! $beneficiaries->end($beneficiary, $reason, $user)) {
            return back()->with('error', 'This resident is no longer a beneficiary of the program.');
        }

        NotificationService::notify(
            User::query()->where('resident_id', $beneficiary->resident_id)->value('id'),
            $beneficiary->resident_id,
            'system',
            'You were removed from a program',
            "{$program->title}: {$reason}",
            null,
            route('programs.show', $program),
        );

        return back()->with('success', 'The beneficiary was removed and the slot is open again.');
    }
}
