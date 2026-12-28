<?php

namespace App\Http\Controllers\Staff;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CalendarPresenter;
use App\Queries\VisitCalendar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The schedules a staff member may see. */
class CalendarController extends Controller
{
    public function __invoke(Request $request, CalendarPresenter $calendar): Response
    {
        Gate::authorize(Permission::CalendarView->value);

        return Inertia::render('staff/calendar', [
            'intro' => VisitCalendar::intro($request->user()),
            'calendar' => $calendar->present($request),
        ]);
    }
}
