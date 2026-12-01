<?php

namespace App\Http\Controllers\Settings;

use App\Concerns\PasswordValidationRules;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The first sign-in of an account whose password someone else chose (see EnsurePasswordChanged).
 * The current password is not asked for: they have just typed it, or they came in with Google and
 * never knew it. Any other session of the account ends, whoever it belongs to.
 */
class ChoosePasswordController extends Controller
{
    use PasswordValidationRules;

    public function edit(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->must_change_password) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('auth/choose-password', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Only for an account that was asked to; anyone else changes theirs in Settings, where
        // the current password is needed.
        abort_unless($user->must_change_password, 403, 'Change your password in Settings.');

        $validated = $request->validate(['password' => $this->passwordRules()]);

        if (Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => 'Choose a password different from the one you were given.']);
        }

        $user->forceFill(['password' => $validated['password'], 'must_change_password' => false])->save();
        $user->endSessions($request->session()->getId());
        $request->session()->regenerate(true);

        AuditLogger::record('choose_password', 'users', $user->id, null, ['name' => $user->name]);

        return redirect()->intended(route('dashboard', absolute: false))->with('success', 'Your password is set. Use it from now on.');
    }
}
