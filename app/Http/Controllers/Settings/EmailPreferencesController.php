<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\AccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class EmailPreferencesController extends Controller
{
    /** The "Email me about new messages and updates" switch, kept as a history of changes. */
    public function update(Request $request, AccountService $accounts): RedirectResponse
    {
        $data = $request->validate(['marketing_emails' => ['required', 'boolean']]);
        $accounts->switchEmail($request->user(), (bool) $data['marketing_emails']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Email preferences saved.')]);

        return to_route('profile.edit');
    }
}
