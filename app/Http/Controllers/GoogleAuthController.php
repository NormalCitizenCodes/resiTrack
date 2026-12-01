<?php

namespace App\Http\Controllers;

use App\Models\Barangay;
use App\Models\User;
use App\Services\AccountStatusGuard;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class GoogleAuthController extends Controller
{
    public function redirect(): SymfonyRedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    /**
     * A signed-in account that still needs verifying proves its email by signing in
     * to the Google account of the same address. It comes back through callback(),
     * the one redirect URI registered with Google.
     */
    public function verify(Request $request): SymfonyRedirectResponse|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('dashboard');
        }

        return Socialite::driver('google')->redirect();
    }

    /**
     * Signed in: this is the verify step (see verifyCurrentAccount). Signed out: an
     * existing account (matched by google_id, or by email, ignoring case) logs straight
     * in, which is also how a resident who forgot their password gets back in; when the
     * Google address is the account's own, that also verifies it. A brand new resident
     * is sent to one extra step, since Google can't supply the barangay_id registration
     * otherwise requires.
     *
     * Deliberately not ->stateless(): this route runs in the normal 'web'
     * session middleware, so Socialite's default state-parameter CSRF check
     * on the OAuth callback applies, same as everywhere else in the app.
     */
    public function callback(Request $request): RedirectResponse
    {
        // Pressing Cancel at Google, an old tab, or Google being unreachable: go back and say so.
        try {
            $googleUser = $request->has('error') ? null : Socialite::driver('google')->user();
        } catch (InvalidStateException|GuzzleException $exception) {
            if (! $exception instanceof InvalidStateException) {
                report($exception);
            }

            $googleUser = null;
        }

        if ($googleUser === null) {
            return redirect()
                ->route($request->user() instanceof User ? 'verification.notice' : 'login')
                ->with('error', 'Google sign-in was not completed. Please try again.');
        }

        $email = $googleUser->getEmail();
        // Google reports whether it has confirmed the address; only an explicit "no" counts against it.
        $raw = $googleUser instanceof AbstractUser ? $googleUser->getRaw() : [];
        $confirmed = ($raw['email_verified'] ?? true) !== false;

        if ($request->user() instanceof User) {
            return $this->verifyCurrentAccount($request->user(), (string) $googleUser->getId(), $email, $confirmed);
        }

        $byGoogleId = User::where('google_id', $googleUser->getId())->first();
        $user = $byGoogleId
            ?? ($email ? User::whereRaw('lower(email) = ?', [Str::lower(trim($email))])->first() : null);

        if ($user) {
            AccountStatusGuard::assertActive($user, 'email');

            // Matching by email is only safe when Google vouches for the address: otherwise
            // anyone could open a Google account under someone else's email and walk in.
            if ($byGoogleId === null && ! $confirmed) {
                return redirect()->route('login')->withErrors(['email' => 'Google has not confirmed that email address yet. Confirm it with Google first, or sign in with your password.']);
            }

            $takeover = $byGoogleId === null && ! $user->hasVerifiedEmail();

            // On a takeover the account moves to this Google account even if another one was
            // linked: the registrant may have linked their own Google, then typed this email.
            if ($takeover || $user->google_id === null) {
                $user->update(['google_id' => $googleUser->getId()]);
            }

            // Nobody had proven this address before now, so whoever registered it may not be
            // the person who just proved it with Google. Turn off every way back in that the
            // registrant could still hold before letting the real owner in.
            if ($takeover) {
                $this->revokeOtherCredentials($user);
            }

            Auth::login($user);
            $request->session()->regenerate();

            if (! $user->hasVerifiedEmail() && $confirmed && $user->ownsEmail($email)) {
                $this->markVerified($user);
            }

            $redirect = redirect()->intended(route('dashboard', absolute: false));

            return $takeover
                ? $redirect->with('success', 'You are signed in with Google. For your safety, any old password on this account no longer works, so keep using Google to sign in.')
                : $redirect;
        }

        $request->session()->put('google_signup', [
            'id' => $googleUser->getId(),
            'name' => $googleUser->getName() ?: $googleUser->getNickname() ?: $googleUser->getEmail(),
            'email' => $googleUser->getEmail(),
        ]);

        return redirect()->route('register.google-complete');
    }

    public function create(Request $request): Response|RedirectResponse
    {
        $profile = $request->session()->get('google_signup');

        if (! $profile) {
            return redirect()->route('register');
        }

        return Inertia::render('auth/register-google-complete', [
            'name' => $profile['name'],
            'email' => $profile['email'],
            'barangays' => Barangay::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function complete(Request $request): RedirectResponse
    {
        $profile = $request->session()->get('google_signup');

        abort_unless($profile, 419);

        $validated = $request->validate([
            'barangay_id' => ['required', 'integer', 'exists:barangays,id'],
        ]);

        if (User::where('email', $profile['email'])->exists()) {
            throw ValidationException::withMessages([
                'barangay_id' => 'An account with this email already exists. Please log in instead.',
            ]);
        }

        $user = User::create([
            'name' => $profile['name'],
            'email' => $profile['email'],
            'google_id' => $profile['id'],
            'barangay_id' => $validated['barangay_id'],
            // Never used to log in (Google is the only path in), but the
            // password column isn't nullable and doesn't need to be for this.
            'password' => Hash::make(Str::random(40)),
        ]);

        // email_verified_at is deliberately not mass-fillable (it shouldn't be settable
        // through any ordinary request payload elsewhere in the app) - Google has
        // already verified this address, so it's set directly here instead.
        $user->forceFill(['email_verified_at' => now()])->save();

        $user->update([
            'registration_id' => 'REG-'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT),
        ]);

        NotificationService::notifyNewResidentRegistration($user);

        $request->session()->forget('google_signup');

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    /**
     * The address must be the account's own: signing in to someone else's Google
     * account proves nothing about this one, so it verifies nothing.
     */
    private function verifyCurrentAccount(User $user, string $googleId, ?string $email, bool $confirmed): RedirectResponse
    {
        if ($user->hasVerifiedEmail()) {
            return redirect()->route('dashboard');
        }

        if (! $user->ownsEmail($email)) {
            return redirect()->route('verification.notice')->with('error', "You signed in to Google as {$email}, but this account is {$user->email}. Sign in to Google with {$user->email}, or ask your Barangay Hall to verify your account.");
        }

        if (! $confirmed) {
            return redirect()->route('verification.notice')->with('error', 'Google has not confirmed that address yet. Confirm it with Google first, or ask your Barangay Hall to verify your account.');
        }

        // Link the Google account too, unless it already belongs to another account.
        if ($user->google_id === null && ! User::where('google_id', $googleId)->exists()) {
            $user->update(['google_id' => $googleId]);
        }

        $this->markVerified($user);

        return redirect()->intended(route('dashboard', absolute: false))->with('success', 'Your account is verified.');
    }

    /**
     * A new random password and remember token, no two-factor or passkeys, and no other signed-in
     * sessions.
     */
    private function revokeOtherCredentials(User $user): void
    {
        $user->forceFill([
            'password' => Hash::make(Str::random(40)),
            'must_change_password' => false,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $user->passkeys()->delete();

        $user->endSessions();
    }

    private function markVerified(User $user): void
    {
        // email_verified_at is deliberately not mass-fillable, so it is set directly.
        $user->forceFill(['email_verified_at' => now()])->save();

        AuditLogger::record('verify_email', 'users', $user->id, null, ['name' => $user->name, 'via' => 'google'], $user->id);
    }
}
