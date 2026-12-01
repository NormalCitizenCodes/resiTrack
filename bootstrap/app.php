<?php

use App\Http\Middleware\DropNestedQuery;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureRegistrationComplete;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RunDailyHousekeeping;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Render (and most PaaS hosts) terminate HTTPS at their edge and forward
        // plain HTTP to the container. Without this, Laravel doesn't know the
        // original request was HTTPS, which breaks asset URLs (mixed content)
        // and secure cookies.
        //
        // Only the host's own hops are trusted: its private network and Cloudflare, which is in
        // front of it. Both append to whatever X-Forwarded-For the visitor sent, so trusting
        // everything ('*') let anyone choose their own IP and walk past the per-IP limits.
        // The list itself is in config/trustedproxy.php, applied by AppServiceProvider.

        $middleware->append(SecurityHeaders::class);

        // The questionnaire stays open on a shared device during a demo, longer than a session lasts.
        // It belongs to no account, so there is nothing a forged request could do in someone's name.
        $middleware->preventRequestForgery(except: ['sus']);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'app_lang', 'resident_lang']);

        $middleware->web(append: [
            DropNestedQuery::class,
            HandleAppearance::class,
            EnsureAccountIsActive::class,
            HandleInertiaRequests::class,
            EnsurePasswordChanged::class,
            AddLinkHeadersForPreloadedAssets::class,
            RunDailyHousekeeping::class,
        ]);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'registration.complete' => EnsureRegistrationComplete::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // PostgreSQL refuses an ID that is not a number, or too big to be one (/residents/abc), with
        // a database error where SQLite just finds nothing. For a page visit both mean "not found".
        $exceptions->map(fn (QueryException $e) => in_array((string) $e->getCode(), ['22P02', '22003'], true) && request()->isMethodSafe()
            ? new NotFoundHttpException('Not found.', $e)
            : $e);

        // A page the browser only PRE-loads (Inertia link hover) while nobody is signed
        // in, for example the split second after logging out, must not become the
        // "intended" page: Laravel would send the next person to log in there (for
        // instance to Help) instead of their dashboard. Only a real visit is remembered.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->headers->get('Purpose') === 'prefetch' && ! $request->expectsJson()) {
                return redirect()->route('login');
            }

            return null;
        });

        // resiTrack sends no email today (see User::sendEmailVerificationNotification),
        // but if a mail transport ever fails (a blocked port, a misconfigured provider)
        // it should never surface as a raw 500.
        $exceptions->render(function (TransportExceptionInterface $e, Request $request) {
            Log::error('Mail transport failed.', ['exception' => $e->getMessage()]);

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Could not send that email right now. Please try again shortly.'], 500);
            }

            return back()->with('error', 'Could not send that email right now. Please try again shortly.');
        });

        // Laravel's own default error pages are plain and unbranded. Render
        // resiTrack's own error page for the status codes a visitor could
        // actually hit, leave everything else (like validation's 422) alone.
        // In debug mode 500 and 503 keep Laravel's detailed page (that is what
        // a developer needs); 401, 403, 404, 413 (files too large) and 429 (going too fast, see
        // AppServiceProvider::configureRateLimiting) look the same everywhere.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();
            $branded = $status === 500 || $status === 503 ? ! app()->hasDebugModeEnabled() : in_array($status, [401, 403, 404, 413, 429], true);

            if ($branded && ! $request->expectsJson()) {
                // Only a 403 carries our own words ("This resident belongs to another barangay."),
                // never another status: a 404's message can name internal models.
                $detail = $status === 403 && $e instanceof HttpExceptionInterface ? trim($e->getMessage()) : null;

                return Inertia::render('error', ['status' => $status, 'detail' => $detail ?: null])
                    ->toResponse($request)
                    ->setStatusCode($status);
            }

            return $response;
        });
    })->create();
