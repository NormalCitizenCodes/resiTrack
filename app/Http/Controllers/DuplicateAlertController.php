<?php

namespace App\Http\Controllers;

use App\Models\DuplicateAlert;
use App\Models\Resident;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BeneficiaryService;
use App\Services\DuplicateScore;
use App\Services\NotificationService;
use App\Services\ResidentStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DuplicateAlertController extends Controller
{
    private const ALREADY_REVIEWED = 'This alert was already reviewed.';

    public function index(Request $request): Response
    {
        $user = $request->user();
        $status = $request->string('status')->value() ?: 'pending';

        $alerts = DuplicateAlert::query()
            ->with([
                'residentOne:id,first_name,last_name,middle_name,date_of_birth,sex,philsys_card_no,barangay_id,household_id,address,is_active',
                'residentOne.barangay:id,name',
                'residentTwo:id,first_name,last_name,middle_name,date_of_birth,sex,philsys_card_no,barangay_id,household_id,address,is_active',
                'residentTwo.barangay:id,name',
                'escalator:id,name',
            ])
            ->when(
                $status === 'escalated',
                fn ($q) => $q->where('status', 'pending')->whereNotNull('escalated_at'),
                fn ($q) => $q->where('status', $status),
            )
            ->inBarangay($user->isSuperAdmin() ? null : $user->barangay_id)
            ->orderByDesc('similarity_score')
            ->orderByDesc('detected_at')
            ->paginate(15)
            ->withQueryString();

        // Why each pair was flagged, worked out from the two records as they are now. It says which
        // fields agree, never what they hold, so it is safe to show for another barangay's record.
        foreach ($alerts as $alert) {
            $alert->setAttribute('match', $alert->residentOne !== null && $alert->residentTwo !== null
                ? DuplicateScore::compare($alert->residentOne, $alert->residentTwo)
                : null);

            // Loaded only to compare. The page does not show them.
            $alert->residentOne?->makeHidden(['address', 'household_id', 'sex']);
            $alert->residentTwo?->makeHidden(['address', 'household_id', 'sex']);
        }

        // Enough of another barangay's record to compare, but not its whole PhilSys number.
        if (! $user->isSuperAdmin()) {
            foreach ($alerts as $alert) {
                foreach ([$alert->residentOne, $alert->residentTwo] as $resident) {
                    if ($resident !== null && $resident->barangay_id !== $user->barangay_id && $resident->philsys_card_no) {
                        $resident->philsys_card_no = '**** '.substr($resident->philsys_card_no, -4);
                    }
                }
            }
        }

        return Inertia::render('duplicate-alerts/index', [
            'alerts' => $alerts,
            'counts' => [
                'pending' => $this->countByStatus($request, 'pending'),
                'escalated' => $this->countByStatus($request, 'escalated'),
                'resolved' => $this->countByStatus($request, 'resolved'),
                'dismissed' => $this->countByStatus($request, 'dismissed'),
            ],
            'filters' => ['status' => $status],
        ]);
    }

    /**
     * Mark the two records as the same person: keep one, deactivate the other. Deactivating is a
     * barangay admin's decision about their own barangay's record only, so a match with another
     * barangay is settled by the barangay whose record is the redundant one. The other side can
     * ask them to (escalate).
     */
    public function resolve(Request $request, DuplicateAlert $alert, ResidentStatus $status, BeneficiaryService $beneficiaries): RedirectResponse
    {
        $this->authorizeReview($request, $alert);

        abort_unless(
            $request->user()->hasRole(User::ROLE_BARANGAY_ADMIN),
            403,
            'Only a Barangay Admin can deactivate a duplicate record. Escalate the alert to your admin.',
        );

        $validated = $request->validate([
            'keep_resident_id' => ['required', 'integer', 'in:'.$alert->resident_id_1.','.$alert->resident_id_2],
        ]);

        $keepId = (int) $validated['keep_resident_id'];
        $kept = Resident::query()->findOrFail($keepId);
        $removed = Resident::query()->findOrFail($keepId === $alert->resident_id_1 ? $alert->resident_id_2 : $alert->resident_id_1);

        abort_unless(
            $removed->barangay_id === $request->user()->barangay_id,
            403,
            'The other record belongs to another barangay. Only their admin can deactivate it.',
        );

        $settled = DB::transaction(function () use ($request, $alert, $status, $beneficiaries, $kept, $removed): bool {
            if (! $this->claimPending($alert, $request->user(), 'resolved')) {
                return false;
            }

            $this->moveAccount($removed, $kept);
            $beneficiaries->moveAll($removed, $kept);

            if ($removed->is_active) {
                $status->deactivate($removed, $request->user());
            }

            if ($removed->barangay_id !== $kept->barangay_id) {
                $removed->update([
                    'transferred_to_barangay' => $kept->barangay_id,
                    'transfer_date' => today(),
                    'transfer_status' => 'confirmed',
                ]);
            }

            $this->clearFlags($alert);

            AuditLogger::record('resolve', 'duplicate_alerts', $alert->id, null, [
                'name' => $removed->full_name,
                'kept_resident_id' => $kept->id,
                'deactivated_resident_id' => $removed->id,
            ]);

            return true;
        });

        return $settled
            ? back()->with('success', 'Duplicate resolved. The redundant record was deactivated.')
            : back()->with('error', self::ALREADY_REVIEWED);
    }

    /**
     * Mark as a false positive: the two records are genuinely different people.
     */
    public function dismiss(Request $request, DuplicateAlert $alert): RedirectResponse
    {
        $this->authorizeReview($request, $alert);

        $dismissed = DB::transaction(function () use ($request, $alert): bool {
            if (! $this->claimPending($alert, $request->user(), 'dismissed')) {
                return false;
            }

            $this->clearFlags($alert);
            AuditLogger::record('dismiss', 'duplicate_alerts', $alert->id);

            return true;
        });

        if (! $dismissed) {
            return back()->with('error', self::ALREADY_REVIEWED);
        }

        return back()->with('success', 'Alert dismissed as a false positive.');
    }

    /**
     * Hands a case to whoever can settle it: a BHW to their barangay admin, and either of them to
     * the other barangay's admin when the match crosses barangays (only that admin may deactivate
     * their own record).
     */
    public function escalate(Request $request, DuplicateAlert $alert): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeBarangay($request, $alert);

        $barangayIds = Resident::query()->whereKey([$alert->resident_id_1, $alert->resident_id_2])->pluck('barangay_id')->unique();

        abort_unless($user->role === User::ROLE_BHW || $barangayIds->count() > 1, 403, 'You can settle this alert yourself.');
        abort_unless($alert->status === 'pending', 422, 'Only pending alerts can be escalated.');
        abort_if($alert->escalated_at !== null, 422, 'This alert was already escalated.');

        $validated = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        $alert->update([
            'escalated_at' => Carbon::now(),
            'escalated_by' => $user->id,
            'escalation_note' => $validated['note'] ?? null,
        ]);

        AuditLogger::record('escalate', 'duplicate_alerts', $alert->id, null, ['note' => $validated['note'] ?? null]);

        User::query()
            ->where('role', User::ROLE_BARANGAY_ADMIN)
            ->whereIn('barangay_id', $barangayIds)
            ->whereKeyNot($user->id)
            ->where('is_active', true)
            ->pluck('id')
            ->each(fn (int $adminId) => NotificationService::notify(
                $adminId,
                null,
                'duplicate_alert',
                'Duplicate alert escalated',
                "{$user->name} escalated a possible duplicate for your review.",
                $user->id,
                '/duplicate-alerts?status=escalated',
            ));

        return back()->with('success', $barangayIds->count() > 1 ? 'Sent to the barangay admins of both barangays.' : 'Alert escalated to the barangay admin.');
    }

    /**
     * Staff may only act on alerts in their own barangay, and once an alert is
     * escalated only a barangay admin may settle it.
     */
    private function authorizeReview(Request $request, DuplicateAlert $alert): void
    {
        $this->authorizeBarangay($request, $alert);

        abort_if(
            $alert->escalated_at !== null && ! $request->user()->hasRole(User::ROLE_BARANGAY_ADMIN),
            403,
            'This alert was escalated and must be reviewed by the barangay admin.',
        );
    }

    private function authorizeBarangay(Request $request, DuplicateAlert $alert): void
    {
        $user = $request->user();

        abort_unless(
            $user->isSuperAdmin()
                || DuplicateAlert::whereKey($alert->id)->inBarangay($user->barangay_id)->exists(),
            403,
            'This alert belongs to another barangay.',
        );
    }

    /**
     * Takes a pending alert for this reviewer. False when someone settled it first: a decided alert
     * is final, so a stale page or a replayed request can never deactivate anyone afterwards.
     */
    private function claimPending(DuplicateAlert $alert, User $reviewer, string $status): bool
    {
        return DuplicateAlert::query()->whereKey($alert->id)->where('status', 'pending')->update([
            'status' => $status,
            'resolved_by' => $reviewer->id,
            'resolved_at' => Carbon::now(),
        ]) === 1;
    }

    /** Clears the duplicate flag on both records when no other alert of theirs is open. */
    private function clearFlags(DuplicateAlert $alert): void
    {
        foreach ([$alert->resident_id_1, $alert->resident_id_2] as $residentId) {
            $stillFlagged = DuplicateAlert::where('status', 'pending')
                ->where(fn ($q) => $q->where('resident_id_1', $residentId)->orWhere('resident_id_2', $residentId))
                ->exists();

            if (! $stillFlagged) {
                Resident::whereKey($residentId)->update(['is_duplicate_flagged' => false]);
            }
        }
    }

    /**
     * The person keeps their login when the record they signed up with is the redundant one. Only
     * within one barangay, and only when the kept record has no login of its own.
     */
    private function moveAccount(Resident $removed, Resident $kept): void
    {
        $account = $removed->portalAccount;

        if ($account === null || $removed->barangay_id !== $kept->barangay_id || $kept->portalAccount()->exists()) {
            return;
        }

        $account->update(['resident_id' => $kept->id]);
        AuditLogger::record('move_account', 'users', $account->id, null, ['name' => $kept->full_name, 'resident_id' => $kept->id]);
    }

    private function countByStatus(Request $request, string $status): int
    {
        $user = $request->user();

        return DuplicateAlert::query()
            ->when(
                $status === 'escalated',
                fn ($q) => $q->where('status', 'pending')->whereNotNull('escalated_at'),
                fn ($q) => $q->where('status', $status),
            )
            ->inBarangay($user->isSuperAdmin() ? null : $user->barangay_id)
            ->count();
    }
}
