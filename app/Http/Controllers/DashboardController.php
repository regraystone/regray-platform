<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Where signing in leads. Each role goes on to its own first page once that is built. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        return $request->user()->can(Permission::LeadsClaim->value)
            ? to_route('marketing.home')
            : Inertia::render('dashboard');
    }
}
