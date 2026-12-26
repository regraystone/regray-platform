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
        $user = $request->user();

        return match (true) {
            $user->can(Permission::LeadsClaim->value) => to_route('marketing.home'),
            $user->can(Permission::QuotationsSubmit->value) => to_route('sales.home'),
            $user->can(Permission::QuotationsDecide->value) => to_route('owner.approvals'),
            $user->can(Permission::PaymentsManage->value) => to_route('accounting.payments'),
            $user->can(Permission::OrdersVerify->value) => to_route('records.checks'),
            $user->can(Permission::JobOrdersCreate->value) => to_route('operations.job-orders'),
            $user->can(Permission::InstallersAssign->value) => to_route('installation.assignments'),
            $user->can(Permission::MaterialsRelease->value) => to_route('supply.releases'),
            $user->can(Permission::SchedulesManage->value) => to_route('project.projects'),
            default => Inertia::render('dashboard'),
        };
    }
}
