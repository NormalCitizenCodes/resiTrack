<?php

namespace App\Providers;

use App\Models\Resident;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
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
        TrustProxies::at(array_map(trim(...), explode(',', (string) config('trustedproxy.proxies'))));

        $this->configureDefaults();
        $this->recordSignIns();
        $this->configureRateLimiting();
    }

    /**
     * Every sign-in goes into the audit trail, so the Activity Log shows when
     * each staff member (and resident) was last active. The user is passed in
     * explicitly: the guard fires Login before it sets the signed-in user.
     */
    protected function recordSignIns(): void
    {
        Event::listen(Login::class, function (Login $event): void {
            $id = (int) $event->user->getAuthIdentifier();

            AuditLogger::record('login', 'users', $id, null, null, $id);
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // No symbol rule: residents found it hard to type one on a phone, and length plus mixed
        // case, a number and the leaked-password check do more for safety than a forced symbol.
        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Named limits for everything a signed-in resident (or a guest) can submit, so one script
     * cannot flood staff queues, notification bells or the Activity Log. Every limit has its own
     * bucket name: an unnamed throttle shares one counter per user across every route. Limits
     * count attempts in the cache, so deleting what was made (a cancelled request) frees nothing.
     */
    protected function configureRateLimiting(): void
    {
        $slowDown = 'You are going a little fast. Please wait a minute, then try again.';

        RateLimiter::for('concerns', fn (Request $request) => [
            $this->limit(Limit::perMinute(3), 'concerns-minute:'.$this->who($request), $slowDown),
            $this->limit(Limit::perDay(10), 'concerns-day:'.$this->who($request), 'You have sent many reports today. Please try again tomorrow, or visit your Barangay Hall if it is urgent.'),
        ]);

        RateLimiter::for('documents', fn (Request $request) => [
            $this->limit(Limit::perMinute(5), 'documents-minute:'.$this->who($request), $slowDown),
            $this->limit(Limit::perDay(10), 'documents-day:'.$this->who($request), 'You have made many certificate requests today. Please try again tomorrow, or visit your Barangay Hall.'),
        ]);

        RateLimiter::for('documents-cancel', fn (Request $request) => [
            $this->limit(Limit::perMinute(10), 'documents-cancel-minute:'.$this->who($request), $slowDown),
            $this->limit(Limit::perDay(20), 'documents-cancel-day:'.$this->who($request), 'You have cancelled many requests today. Please try again tomorrow, or visit your Barangay Hall.'),
        ]);

        // The same route lets barangay staff endorse residents in bulk, so only residents count.
        RateLimiter::for('program-apply', function (Request $request) use ($slowDown) {
            if ($request->user()?->role !== User::ROLE_RESIDENT) {
                return Limit::none();
            }

            return [
                $this->limit(Limit::perMinute(10), 'program-apply-minute:'.$this->who($request), $slowDown),
                $this->limit(Limit::perDay(30), 'program-apply-day:'.$this->who($request), 'You have sent many program applications today. Please try again tomorrow.'),
            ];
        });

        // Fortify's own confirm-password route has no limit, and each try is a password guess.
        // That page has no toasts, so the message goes on its password field.
        RateLimiter::for('password-confirm', fn (Request $request) => Limit::perMinute(6)
            ->by('password-confirm:'.$this->who($request))
            ->response(fn (Request $request, array $headers) => $request->expectsJson()
                ? response()->json(['message' => $slowDown], 429, $headers)
                : back()->withErrors(['password' => $slowDown])));

        // Each send carries up to a dozen photos for staff to review, so keep it to a few a day.
        RateLimiter::for('registration-form', fn (Request $request) => [
            $this->limit(Limit::perMinute(6), 'registration-form-minute:'.$this->who($request), $slowDown),
            $this->limit(Limit::perDay(15), 'registration-form-day:'.$this->who($request), 'You have sent your registration form many times today. Please try again tomorrow, or visit your Barangay Hall.'),
        ]);

        RateLimiter::for('profile-edits', fn (Request $request) => [
            $this->limit(Limit::perMinute(10), 'profile-edits-minute:'.$this->who($request), $slowDown),
            $this->limit(Limit::perHour(30), 'profile-edits-hour:'.$this->who($request), 'You have saved your profile many times in the last hour. Please try again later.'),
        ]);

        // Keyed by the household, not the person: any adult may choose the head, so two adults
        // taking turns must still share one allowance.
        RateLimiter::for('household-leader', function (Request $request) {
            $residentId = $request->user()?->resident_id;
            $householdId = $residentId ? Resident::whereKey($residentId)->value('household_id') : null;
            $household = $householdId ? "household:{$householdId}" : $this->who($request);

            return [
                $this->limit(Limit::perHour(6), 'household-leader-hour:'.$household, 'Your household head was changed several times in the last hour. Please try again later, or visit your Barangay Hall.'),
                $this->limit(Limit::perDay(12), 'household-leader-day:'.$household, 'Your household head was changed many times today. Please try again tomorrow, or visit your Barangay Hall.'),
            ];
        });

        RateLimiter::for('account-requests', fn (Request $request) => $this->limit(
            Limit::perHour(5),
            'account-requests:'.$this->who($request),
            'You have sent several account requests in the last hour. Please try again later.',
        ));

        RateLimiter::for('notifications', fn (Request $request) => $this->limit(Limit::perMinute(60), 'notifications:'.$this->who($request), $slowDown));

        RateLimiter::for('onboarding', fn (Request $request) => $this->limit(Limit::perMinute(20), 'onboarding:'.$this->who($request), $slowDown));

        // Everyone at a demo shares one internet address, so this leaves room for a full hall.
        RateLimiter::for('sus', fn (Request $request) => [
            $this->limit(Limit::perMinute(30), 'sus-minute:'.$request->ip(), $slowDown),
            $this->limit(Limit::perDay(400), 'sus-day:'.$request->ip(), 'Too many answers were sent from this connection today. Please try again tomorrow.'),
        ]);

        // Browsers report scripts the content policy stopped (CspReportController). No answer is needed.
        RateLimiter::for('csp-reports', fn (Request $request) => [
            Limit::perMinute(20)->by('csp-reports:'.$request->ip())->response(fn () => response()->noContent()),
            Limit::perMinute(120)->by('csp-reports:everyone')->response(fn () => response()->noContent()),
        ]);

        RateLimiter::for('password-change', fn (Request $request) => $this->limit(Limit::perMinute(6), 'password-change:'.$this->who($request), $slowDown));

        // Guests looking up a deactivated account: stops a script stepping through Resident IDs.
        // Guest pages show no toasts, so going over simply shows the branded 429 page.
        RateLimiter::for('account-reactivation', fn (Request $request) => Limit::perMinute(10)->by('account-reactivation:'.$request->ip()));

        // A backstop over every signed-in page where only a resident's submissions count. Staff
        // do bulk work all day, and opening pages is never limited.
        RateLimiter::for('resident-writes', function (Request $request) use ($slowDown) {
            if ($request->isMethodSafe() || $request->user()?->role !== User::ROLE_RESIDENT) {
                return Limit::none();
            }

            return [
                $this->limit(Limit::perMinute(30), 'resident-writes-minute:'.$this->who($request), $slowDown),
                $this->limit(Limit::perDay(300), 'resident-writes-day:'.$this->who($request), 'You have done a lot on resiTrack today. Please try again tomorrow, or visit your Barangay Hall if it is urgent.'),
            ];
        });
    }

    /**
     * The signed-in user, or the visitor's IP address for a guest.
     */
    private function who(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return $id !== null ? "user:{$id}" : 'ip:'.$request->ip();
    }

    /**
     * Gives a limit its own bucket and a friendly answer when it runs out: a form goes back to
     * its page with the message as a toast, a JSON caller gets the message, and a plain page
     * visit falls through to the branded 429 page.
     */
    private function limit(Limit $limit, string $key, string $message): Limit
    {
        return $limit->by($key)->response(function (Request $request, array $headers) use ($message) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 429, $headers);
            }

            if ($request->isMethodSafe()) {
                throw new ThrottleRequestsException('Too Many Attempts.', null, $headers);
            }

            // Sent as an error too, so the form keeps what the person typed instead of
            // clearing itself as it does after a successful send.
            return back()->withErrors(['limit' => $message])->with('error', $message);
        });
    }
}
