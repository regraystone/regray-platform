<?php

namespace App\Http\Controllers\Client;

use App\Enums\ScheduleDecision;
use App\Http\Controllers\Controller;
use App\Models\Inquiry;
use App\Models\Schedule;
use App\Models\User;
use App\Services\ScheduleService;
use App\Support\DateRange;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Where a client approves the dates of their inquiry, or asks for another date. */
class ScheduleController extends Controller
{
    public function show(Request $request, Inquiry $inquiry): Response
    {
        $this->own($request->user(), $inquiry);
        $inquiry->load(ScheduleService::LOAD);
        $schedule = $inquiry->latestSchedule();
        abort_if($schedule === null, 404);

        $approved = $inquiry->approvedSchedule();
        $answer = $schedule->response;

        return Inertia::render('client/schedule', [
            'inquiry' => ['reference' => $inquiry->reference, 'title' => $inquiry->title()],
            'schedule' => [
                ...self::dates($schedule),
                'id' => $schedule->id,
                'sent' => LocalTime::shortDay($schedule->sent_at),
                'answer' => $answer === null ? null : [
                    'approved' => $answer->decision === ScheduleDecision::Approved,
                    'day' => LocalTime::shortDay($answer->responded_at),
                    'reason' => $answer->reason,
                ],
            ],
            // The dates in force while newer ones wait. Why they changed is for the staff.
            'before' => $approved === null || $approved->is($schedule) ? null : self::dates($approved),
            // Null when they can answer.
            'closed' => match (true) {
                ScheduleService::locked($inquiry) !== null => "This project is {$inquiry->status->clientLabel()}, so its dates can no longer be answered.",
                ScheduleService::lapsed($inquiry) => 'These dates passed before you answered. We will send you new ones.',
                default => null,
            },
        ]);
    }

    public function store(Request $request, Inquiry $inquiry, Schedule $schedule, ScheduleService $schedules): RedirectResponse
    {
        $this->own($request->user(), $inquiry);
        abort_unless($schedule->inquiry_id === $inquiry->id, 404);

        $data = $request->validate([
            'decision' => ['required', Rule::enum(ScheduleDecision::class)],
            'reason' => ['nullable', 'required_if:decision,'.ScheduleDecision::AnotherDate->value, 'string', 'max:500'],
        ], ['reason.required_if' => 'Tell us which dates suit you better.']);

        $decision = ScheduleDecision::from($data['decision']);
        $schedules->respond($schedule, $request->user(), $decision, $decision === ScheduleDecision::AnotherDate ? $data['reason'] : null);
        Inertia::flash('toast', ['type' => 'success', 'message' => $decision === ScheduleDecision::Approved
            ? 'Thank you. Your dates are set.'
            : 'Thank you. We will send you new dates.']);

        return to_route('client.schedules.show', $inquiry);
    }

    private function own(User $user, Inquiry $inquiry): void
    {
        abort_unless($inquiry->client->user_id === $user->id, 404);
    }

    /** @return array{delivery: string, takes: string, projects: list<array{name: string, days: string}>, done: string|null} */
    private static function dates(Schedule $schedule): array
    {
        return [
            'delivery' => LocalTime::day($schedule->delivery_starts_at).', '.LocalTime::clock($schedule->delivery_starts_at),
            'takes' => ScheduleService::takes($schedule),
            'projects' => array_values($schedule->projects->map(fn ($row): array => [
                'name' => $row->project->name,
                'days' => DateRange::days($row->starts_on, $row->ends_on),
            ])->all()),
            'done' => $schedule->endsOn()?->format('D, M j, Y'),
        ];
    }
}
