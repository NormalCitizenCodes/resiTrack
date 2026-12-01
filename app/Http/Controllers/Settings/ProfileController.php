<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            // True only when this account is actually held for verification (a self-registered
            // resident whose email is not verified yet), not for every account type.
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail && ! $request->user()->hasVerifiedEmail(),
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Staff close their own account: it is deactivated, never deleted, so what they did stays in
     * the Activity Log under their name and an admin can turn it back on.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        abort_if($user->role === User::ROLE_RESIDENT, 403, 'Residents must request account deletion through an administrator.');

        if ($user->isSuperAdmin() && User::query()->where('role', User::ROLE_SUPER_ADMIN)->where('is_active', true)->whereKeyNot($user->id)->doesntExist()) {
            throw ValidationException::withMessages(['password' => 'You are the only active Super Admin, so this account cannot be closed.']);
        }

        AuditLogger::record('self_deactivate', 'users', $user->id, null, ['name' => $user->name]);

        Auth::logout();

        $user->update(['is_active' => false, 'deactivated_at' => now(), 'deactivated_by' => $user->id]);
        $user->endSessions();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
