<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\PasswordRecoveryRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\GuestFormThrottle;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class PasswordRecoveryController extends Controller
{
    private const CONFIRMATION = 'If that email address has a resiTrack account, a recovery request was sent. Please visit your Barangay Office with a valid ID. Residents can ask a Barangay Health Worker (BHW), and staff can ask their admin, to check their identity and set a new password.';

    public function index(Request $request): Response
    {
        $user = $request->user();

        $recoveryRequests = PasswordRecoveryRequest::query()
            ->with(['user:id,name,email,role', 'resident:id,first_name,last_name', 'barangay:id,name'])
            ->where('reviewer_role', $user->role)
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('barangay_id', $user->barangay_id))
            ->latest()
            ->get();

        return Inertia::render('account-recovery/index', [
            'recoveryRequests' => $recoveryRequests,
            'reviewerRole' => $user->role,
            'highlight' => $request->integer('highlight') ?: null,
            // The requests this reviewer approved and may still set a password for. The token stays
            // in their session (never in the address or the page), so it survives a refresh but
            // cannot be copied, logged or used by anyone else.
            'canSetPassword' => $recoveryRequests->filter(fn (PasswordRecoveryRequest $item) => $this->holdsToken($request, $item))->pluck('id')->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        GuestFormThrottle::assertNotExceeded('password-recovery', 'email');

        $request->validate(['email' => ['required', 'string', 'email']]);

        $email = $request->string('email')->toString();
        $account = User::whereRaw('lower(email) = ?', [Str::lower(trim($email))])->first();

        // Every address gets the same answer, so this form never tells a stranger who has an
        // account. A super admin is recovered by the system administrator, not here.
        if ($account === null || ! $account->is_active || $account->isSuperAdmin()) {
            return back()->with('status', self::CONFIRMATION);
        }

        // Repeated submissions for the same account (someone double-clicking, or a
        // script probing) used to create a fresh row and re-notify every reviewer
        // each time. One pending request per account is enough.
        if (PasswordRecoveryRequest::where('user_id', $account->id)->where('status', PasswordRecoveryRequest::STATUS_PENDING)->exists()) {
            return back()->with('status', self::CONFIRMATION);
        }

        [$reviewerRole, $reviewers] = $this->reviewersFor($account);

        $recoveryRequest = PasswordRecoveryRequest::create([
            'user_id' => $account->id,
            'resident_id' => $account->resident_id,
            'barangay_id' => $account->barangay_id,
            'reviewer_role' => $reviewerRole,
            'status' => PasswordRecoveryRequest::STATUS_PENDING,
        ]);

        $reviewers->each(fn (User $reviewer) => AppNotification::create([
            'user_id' => $reviewer->id,
            'resident_id' => $account->resident_id,
            'related_user_id' => $account->id,
            'type' => 'password_recovery',
            'action_url' => route('account-recovery.index', ['highlight' => $recoveryRequest->id]),
            'title' => 'New account recovery request',
            'message' => "{$account->name} needs password recovery assistance.",
            'is_read' => false,
        ]));

        return back()->with('status', self::CONFIRMATION);
    }

    /**
     * Who reviews this account's recovery request: a resident's own BHWs, a BHW's own
     * barangay admins (or, if that barangay has none active, every super admin so the
     * request never sits with nobody to see it), or a barangay admin's super admins.
     *
     * @return array{0: string, 1: Collection<int, User>}
     */
    private function reviewersFor(User $account): array
    {
        if ($account->role === User::ROLE_RESIDENT) {
            return [User::ROLE_BHW, User::where('role', User::ROLE_BHW)->where('barangay_id', $account->barangay_id)->get()];
        }

        if ($account->role === User::ROLE_BHW) {
            $admins = User::where('role', User::ROLE_BARANGAY_ADMIN)->where('barangay_id', $account->barangay_id)->get();

            return $admins->isNotEmpty()
                ? [User::ROLE_BARANGAY_ADMIN, $admins]
                : [User::ROLE_SUPER_ADMIN, User::where('role', User::ROLE_SUPER_ADMIN)->get()];
        }

        return [User::ROLE_SUPER_ADMIN, User::where('role', User::ROLE_SUPER_ADMIN)->get()];
    }

    public function approve(Request $request, PasswordRecoveryRequest $recoveryRequest): RedirectResponse
    {
        $this->ensureOwnBarangay($request, $recoveryRequest);

        if ($recoveryRequest->status !== PasswordRecoveryRequest::STATUS_PENDING) {
            return back()->with('error', 'This recovery request has already been reviewed.');
        }

        $token = Str::random(64);
        $recoveryRequest->update([
            'status' => PasswordRecoveryRequest::STATUS_APPROVED,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'recovery_token_hash' => hash('sha256', $token),
            'token_expires_at' => now()->addMinutes(15),
        ]);
        AuditLogger::record('approve', 'password_recovery_requests', $recoveryRequest->id, null, ['name' => $recoveryRequest->user?->name]);

        $request->session()->put($this->tokenKey($recoveryRequest), $token);

        return redirect()->route('account-recovery.index', ['highlight' => $recoveryRequest->id]);
    }

    public function reject(Request $request, PasswordRecoveryRequest $recoveryRequest): RedirectResponse
    {
        $this->ensureOwnBarangay($request, $recoveryRequest);

        if ($recoveryRequest->status !== PasswordRecoveryRequest::STATUS_PENDING) {
            return back()->with('error', 'This recovery request has already been reviewed.');
        }

        $recoveryRequest->update([
            'status' => PasswordRecoveryRequest::STATUS_REJECTED,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);
        AuditLogger::record('reject', 'password_recovery_requests', $recoveryRequest->id, null, ['name' => $recoveryRequest->user?->name]);

        return back()->with('success', 'Recovery request rejected. The account password stays the same.');
    }

    public function updatePassword(Request $request, PasswordRecoveryRequest $recoveryRequest): RedirectResponse
    {
        $this->ensureOwnBarangay($request, $recoveryRequest);
        abort_unless($this->holdsToken($request, $recoveryRequest), 404, 'This recovery request is invalid or has expired.');

        $validated = $request->validate([
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ]);

        // The person types it themselves at the desk, so there is nothing to replace later.
        $recoveryRequest->user->forceFill(['password' => $validated['password'], 'must_change_password' => false])->save();
        $recoveryRequest->user->endSessions();
        $request->session()->forget($this->tokenKey($recoveryRequest));

        AuditLogger::record('password_reset', 'users', $recoveryRequest->user->id, null, ['name' => $recoveryRequest->user->name]);
        $recoveryRequest->update([
            'recovery_token_hash' => null,
            'token_expires_at' => null,
        ]);

        // Only a signed-in reviewer can reach this route, so sending them to the
        // login page bounced them to the dashboard and the message was lost.
        return redirect()
            ->route('account-recovery.index', ['highlight' => $recoveryRequest->id])
            ->with('success', "Password changed. {$recoveryRequest->user->name} can now log in with the new password.");
    }

    private function tokenKey(PasswordRecoveryRequest $recoveryRequest): string
    {
        return 'account_recovery.'.$recoveryRequest->id;
    }

    /** Whether this browser session is the one that approved the request, in the last 15 minutes. */
    private function holdsToken(Request $request, PasswordRecoveryRequest $recoveryRequest): bool
    {
        $token = $request->session()->get($this->tokenKey($recoveryRequest));

        return is_string($token)
            && $recoveryRequest->status === PasswordRecoveryRequest::STATUS_APPROVED
            && $recoveryRequest->recovery_token_hash !== null
            && $recoveryRequest->token_expires_at?->isFuture()
            && hash_equals($recoveryRequest->recovery_token_hash, hash('sha256', $token));
    }

    private function ensureOwnBarangay(Request $request, PasswordRecoveryRequest $recoveryRequest): void
    {
        $user = $request->user();

        if ($user->role !== $recoveryRequest->reviewer_role) {
            abort(403, 'This recovery request is not yours to review.');
        }

        if (! $user->isSuperAdmin() && $user->barangay_id !== $recoveryRequest->barangay_id) {
            abort(403, 'This recovery request belongs to another barangay.');
        }
    }
}
