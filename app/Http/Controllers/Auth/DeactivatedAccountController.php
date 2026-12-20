<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** "Your account is deactivated": its user takes it back before it is deleted. */
class DeactivatedAccountController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $deleteAfter = $request->user()->profile?->delete_after;

        if ($deleteAfter === null) {
            return redirect()->intended(route('dashboard'));
        }

        return Inertia::render('auth/deactivated', ['deleteAfter' => $deleteAfter->toIso8601String()]);
    }

    public function store(Request $request, AccountService $accounts): RedirectResponse
    {
        $accounts->reactivate($request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Welcome back. Your account is active again.']);

        return redirect()->intended(route('dashboard'));
    }
}
