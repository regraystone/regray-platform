<?php

namespace App\Http\Controllers\Staff;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CalendarPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The visits and target dates a staff member may see, by day, week, two weeks or month. */
class CalendarController extends Controller
{
    public function __invoke(Request $request, CalendarPresenter $calendar): Response
    {
        Gate::authorize(Permission::CalendarView->value);

        return Inertia::render('staff/calendar', ['calendar' => $calendar->present($request)]);
    }
}
