<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;

/**
 * "Email me a link": for a signed-in user who is asked for a password they
 * forgot, or never chose because they signed up with Google. The link only
 * opens signed out, so they are signed out here.
 */
class PasswordLinkController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        Password::sendResetLink(['email' => $request->user()->email]);

        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'We emailed you a link. Use it to set your password, then sign in.');
    }
}
