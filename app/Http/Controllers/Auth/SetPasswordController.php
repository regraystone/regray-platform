<?php

namespace App\Http\Controllers\Auth;

use App\Concerns\PasswordValidationRules;
use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Set your password": an account made with a temporary password chooses its
 * own before using the system.
 */
class SetPasswordController extends Controller
{
    use PasswordValidationRules;

    public function show(Request $request): Response|RedirectResponse
    {
        if (! $request->user()?->mustChangePassword()) {
            return redirect()->intended(route('dashboard'));
        }

        return Inertia::render('auth/set-password', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user?->mustChangePassword()) {
            return redirect()->intended(route('dashboard'));
        }

        $validated = $request->validate([
            'password' => [
                ...$this->passwordRules(),
                function (string $attribute, mixed $value, Closure $fail) use ($user): void {
                    if (is_string($value) && Hash::check($value, $user->password)) {
                        $fail('Choose a password different from the temporary one.');
                    }
                },
            ],
        ]);

        $user->forceFill(['password' => $validated['password']])->save();
        $user->profile?->forceFill(['must_change_password' => false])->save();

        return redirect()->intended(route('dashboard'));
    }
}
