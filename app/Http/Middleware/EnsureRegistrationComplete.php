<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A self-registered resident not yet profiled must first send their RBI form, then wait for the
 * barangay to approve it, so until then the registration form is the only page they open. It
 * runs before `verified`, so a new account lands on the form instead of the email notice:
 * approving the form verifies the account too.
 */
class EnsureRegistrationComplete
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isPendingProfiling()) {
            if ($request->expectsJson()) {
                abort(403, 'Finish your registration form first.');
            }

            return redirect()->route('registration-form.show');
        }

        return $next($request);
    }
}
