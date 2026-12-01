<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every search box and filter is a single value, so ?search[]=x is never a real visit. Such a
 * value is dropped before it reaches a controller (which would fail turning a list into text),
 * and the page opens as if the filter was not there. Other submitted forms are not touched:
 * their fields are validated.
 */
class DropNestedQuery
{
    /** The only address parameters that really are lists. */
    private const LISTS = ['sector_ids'];

    public function handle(Request $request, Closure $next): Response
    {
        foreach ($request->query->all() as $key => $value) {
            if (is_array($value) && ! in_array($key, self::LISTS, true)) {
                $request->query->remove($key);
                $request->request->remove($key);
            }
        }

        // Fortify changes the email to lowercase before validating it, and these forms hold text only.
        if ($request->isMethod('POST') && $request->is('login', 'register')) {
            foreach (array_filter($request->input(), is_array(...)) as $key => $value) {
                $request->offsetUnset($key);
            }
        }

        return $next($request);
    }
}
