<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An account made with a temporary password chooses its own before anything
 * else ("Set your password").
 */
class EnsurePasswordIsSet
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->mustChangePassword()) {
            return $request->expectsJson()
                ? abort(403, 'Set your password first.')
                : redirect()->guest(route('password.set'));
        }

        return $next($request);
    }
}
