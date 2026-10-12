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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordRecoveryController extends Controller
{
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
            // Passed as a query param (not a one-time session flash) so the
            // inline password form keeps working across a refresh or a tab
            // switch, not just the single request right after approving.
            'recoveryToken' => $request->string('token')->value() ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        GuestFormThrottle::assertNotExceeded('password-recovery', 'email');

        $request->validate(['email' => ['required', 'string', 'email']]);

        $email = $request->string('email')->toString();
        $account = User::where('email', $email)->first();

        if (! $account) {
            throw ValidationException::withMessages([
                'email' => 'No account is registered with this email address. Please visit the Barangay Office or ask a BHW to register for an account.',
            ]);
        }

        if ($account->isSuperAdmin()) {
            throw ValidationException::withMessages([
                'email' => 'Super Admin accounts cannot be recovered here. Contact the system administrator directly.',
            ]);
        }

        // Repeated submissions for the same account (someone double-clicking, or a
        // script probing) used to create a fresh row and re-notify every reviewer
        // each time. One pending request per account is enough.
        if (PasswordRecoveryRequest::where('user_id', $account->id)->where('status', PasswordRecoveryRequest::STATUS_PENDING)->exists()) {
            return back()->with('status', $this->confirmationMessage($account));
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

        return back()->with('status', $this->confirmationMessage($account));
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

    private function confirmationMessage(User $account): string
    {
        return match (true) {
            $account->role === User::ROLE_RESIDENT => 'Account Found. Please visit the Barangay Office and ask a Barangay Health Worker (BHW) for account recovery assistance. The BHW will verify your identity and approve your password recovery request.',
            default => 'Account Found. A request has been sent for review. You will need to be verified before your password can be reset.',
        };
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

        return redirect()->route('account-recovery.index', ['highlight' => $recoveryRequest->id, 'token' => $token]);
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

    public function password(string $token): Response
    {
        $recoveryRequest = $this->requestForToken($token);

        return Inertia::render('account-recovery/password', [
            'token' => $token,
            'email' => $recoveryRequest->user->email,
        ]);
    }

    public function updatePassword(Request $request, string $token): RedirectResponse
    {
        $recoveryRequest = $this->requestForToken($token);

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $recoveryRequest->user->update(['password' => Hash::make($validated['password'])]);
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

    private function requestForToken(string $token): PasswordRecoveryRequest
    {
        $recoveryRequest = PasswordRecoveryRequest::query()
            ->with('user:id,name,email')
            ->where('status', PasswordRecoveryRequest::STATUS_APPROVED)
            ->where('token_expires_at', '>', now())
            ->get()
            ->first(fn (PasswordRecoveryRequest $request): bool => hash_equals($request->recovery_token_hash ?? '', hash('sha256', $token)));

        if (! $recoveryRequest) {
            abort(404, 'This recovery request is invalid or has expired.');
        }

        return $recoveryRequest;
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
