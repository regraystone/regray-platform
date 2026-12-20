<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A deactivated account cannot be used. One its own user deactivated can be
 * taken back first ("Your account is deactivated"); any other is signed out.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $profile = $request->user()?->profile;

        if ($profile?->deactivated_at === null) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, 'This account is deactivated.');
        }

        if ($profile->delete_after !== null) {
            return redirect()->guest(route('account.deactivated'));
        }

        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('authError', 'This account is deactivated. Please contact an administrator for assistance.');
    }
}
