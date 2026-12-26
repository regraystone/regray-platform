<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
use App\Http\Presenters\ProjectPresenter;
use App\Models\Inquiry;
use App\Models\InstallerAssignment;
use App\Services\MaterialReleaseService;
use App\Services\ScheduleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** One schedule for the whole inquiry: the delivery, each project and its installers, sent to the client to approve. */
class ScheduleController extends Controller
{
    public function show(Inquiry $inquiry): Response
    {
        $inquiry->load('statusHistory');
        Gate::authorize('view', $inquiry);
        $inquiry->load([...ProjectPresenter::LOAD, ...MaterialReleaseService::LOAD]);

        return Inertia::render('project/schedule', [
            'schedule' => ProjectPresenter::schedule($inquiry),
            'progress_url' => route('project.projects.show', $inquiry, absolute: false),
            'inquiry_url' => route('project.inquiries.show', $inquiry, absolute: false),
        ]);
    }

    public function store(Request $request, Inquiry $inquiry, ScheduleService $schedules): RedirectResponse
    {
        $inquiry->load('statusHistory');
        Gate::authorize('view', $inquiry);

        $data = $request->validate([
            'delivery_date' => ['required', 'date_format:Y-m-d'],
            'delivery_time' => ['required', 'date_format:H:i'],
            'delivery_hours' => ['required', 'integer', 'between:1,'.ScheduleService::MAX_HOURS],
            'projects' => ['required', 'array', 'max:5'],
            'projects.*.id' => ['required', 'integer'],
            'projects.*.starts_on' => ['required', 'date_format:Y-m-d'],
            'projects.*.days' => ['required', 'integer', 'between:1,365'],
            'projects.*.extra' => ['array', 'max:60'],
            'projects.*.extra.*' => ['date_format:Y-m-d'],
            'installers' => ['array', 'max:100'],
            'installers.*.id' => ['required', 'integer'],
            'installers.*.starts_on' => ['required', 'date_format:Y-m-d'],
            'installers.*.days' => ['required', 'integer', 'between:1,365'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'delivery_date.required' => 'Choose the delivery date.',
            'delivery_time.required' => 'Choose the delivery time.',
            'delivery_hours.*' => 'Between 1 and '.ScheduleService::MAX_HOURS.' hours.',
            'projects.*.starts_on.*' => 'Choose when it starts.',
            'projects.*.days.*' => 'Between 1 and 365 working days.',
            'installers.*.starts_on.*' => 'Choose when they start.',
            'installers.*.days.*' => 'Between 1 and 365 working days.',
        ]);

        $sent = $schedules->save($inquiry, $request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => $sent === null
            ? 'Installer dates saved. The client’s dates did not change.'
            : "{$sent->name()} sent to {$inquiry->client->full_name} for approval."]);

        return back(303);
    }

    public function requestChange(Request $request, Inquiry $inquiry, InstallerAssignment $assignment, ScheduleService $schedules): RedirectResponse
    {
        Gate::authorize('installers.request-change');
        $inquiry->load('statusHistory');
        Gate::authorize('view', $inquiry);
        abort_unless($assignment->project->inquiry_id === $inquiry->id, 404);

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say why they need someone else.']);

        $schedules->requestChange($assignment, $request->user(), $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => "The Installation Coordinator was asked to reassign {$assignment->installer->name}."]);

        return back(303);
    }
}
