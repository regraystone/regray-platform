<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The roles that must sign in with two-factor authentication, such as the
 * Owner, set it up before they open anything of the business.
 */
class EnsureTwoFactorIsOn
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->mustSetUpTwoFactor()) {
            if ($request->expectsJson()) {
                abort(403, 'Turn on two-factor authentication first.');
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => 'Turn on two-factor authentication first. Your role needs it.']);

            return redirect()->route('security.edit');
        }

        return $next($request);
    }
}
