<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Models\Barangay;
use App\Models\Resident;
use App\Models\User;
use App\Services\AccountStatusGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);

        // Default Fortify auth only checks email/password - deactivated staff
        // (see StaffController) must be rejected here too, not just once logged in.
        Fortify::authenticateUsing(function (Request $request) {
            $identifier = trim((string) $request->input(Fortify::username()));
            $user = User::where(function ($query) use ($identifier) {
                if (str_contains($identifier, '@')) {
                    $query->where('email', $identifier);
                } else {
                    // The Resident ID may be typed with spaces or hyphens: RES 018 26 00045.
                    $query->whereHas('resident', fn ($resident) => $resident->whereIn('resident_id', Resident::officialIdSpellings($identifier)));
                }
            })
                ->first();

            if (! $user || ! Hash::check($request->password, $user->password)) {
                return null;
            }

            AccountStatusGuard::assertActive($user, Fortify::username());

            return $user;
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
            'error' => $request->session()->get('error'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        // No email is sent: the page offers Google (same address) and the Barangay Hall.
        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'email' => $request->user()?->email,
            'error' => $request->session()->get('error'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'barangays' => Barangay::orderBy('name')->get(['id', 'name']),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            // Keyed by the account the input reaches, not by what was typed: a Resident ID signs
            // in with any spaces, hyphens or dots, and each spelling must not get fresh tries.
            $typed = trim((string) $request->input(Fortify::username()));
            $account = Str::transliterate(Str::lower(str_contains($typed, '@') ? $typed : Resident::normalizeOfficialId($typed)));

            return [
                Limit::perMinute(5)->by($account.'|'.$request->ip()),
                // From every address at once, so guessing one account's password stays slow.
                Limit::perHour(30)->by('account:'.$account),
            ];
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
