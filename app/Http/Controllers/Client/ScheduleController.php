<?php

namespace App\Http\Controllers\Client;

use App\Enums\ScheduleDecision;
use App\Http\Controllers\Controller;
use App\Models\Inquiry;
use App\Models\Schedule;
use App\Models\User;
use App\Services\ScheduleService;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Where a client approves the dates of their inquiry, or asks for another date. */
class ScheduleController extends Controller
{
    /** What the notices and emails open: the calendar, with these dates in a window over it. */
    public function show(Request $request, Inquiry $inquiry): RedirectResponse
    {
        $this->own($request->user(), $inquiry);

        return to_route('client.calendar', ['schedule' => $inquiry->reference]);
    }

    public function store(Request $request, Inquiry $inquiry, Schedule $schedule, ScheduleService $schedules): RedirectResponse
    {
        $this->own($request->user(), $inquiry);
        abort_unless($schedule->inquiry_id === $inquiry->id, 404);

        $data = $request->validate([
            'decision' => ['required', Rule::enum(ScheduleDecision::class)],
            'date' => ['nullable', 'required_if:decision,'.ScheduleDecision::AnotherDate->value, 'date_format:Y-m-d', 'after_or_equal:'.LocalTime::now()->format('Y-m-d')],
            'reason' => ['nullable', 'required_if:decision,'.ScheduleDecision::AnotherDate->value, 'string', 'max:500'],
        ], [
            'date.required_if' => 'Choose the date you prefer.',
            'date.after_or_equal' => 'Choose a day from today on.',
            'reason.required_if' => 'Tell us why you need another date.',
        ]);

        $decision = ScheduleDecision::from($data['decision']);
        $isAnother = $decision === ScheduleDecision::AnotherDate;
        $schedules->respond($schedule, $request->user(), $decision, $isAnother ? $data['reason'] : null, preferred: $isAnother ? LocalTime::parse($data['date']) : null);
        Inertia::flash('toast', ['type' => 'success', 'message' => $decision === ScheduleDecision::Approved
            ? 'Thank you. Your dates are set.'
            : 'Thank you. We will send you new dates.']);

        return to_route('client.calendar');
    }

    private function own(User $user, Inquiry $inquiry): void
    {
        abort_unless($inquiry->client->user_id === $user->id, 404);
    }
}
