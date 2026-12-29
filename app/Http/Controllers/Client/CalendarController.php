<?php

namespace App\Http\Controllers\Client;

use App\Enums\BookingStatus;
use App\Enums\DeliveryMethod;
use App\Enums\InquiryStatus;
use App\Enums\ScheduleDecision;
use App\Enums\SiteVisitDecision;
use App\Enums\SiteVisitState;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CalendarPresenter;
use App\Http\Requests\Sales\SiteVisitRequest;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\ScheduleProject;
use App\Models\SiteVisit;
use App\Queries\VisitCalendar;
use App\Services\ScheduleService;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A client's first page: their visits, deliveries, project days and target dates. */
class CalendarController extends Controller
{
    public function __invoke(Request $request, CalendarPresenter $calendar): Response
    {
        // Staff have their own.
        abort_if($request->user()->isStaff(), 404);
        $client = $request->user()->client;

        return Inertia::render('client/calendar', [
            'calendar' => $calendar->present($request),
            'waiting' => $client === null ? [] : self::waiting($client),
            'schedule' => $client === null ? null : self::schedule($client, $request->query('schedule')),
            'visits' => $client === null ? [] : self::visits($client),
            'visit' => $client === null ? null : self::visit($client, $request->integer('visit')),
            'today' => LocalTime::now()->format('Y-m-d'),
            'is_empty' => $client === null || ! self::hasSchedules($client),
        ]);
    }

    /**
     * The inquiries whose dates the client still has to approve.
     *
     * @return list<array{reference: string, title: string}>
     */
    private static function waiting(Client $client): array
    {
        return array_values($client->inquiries()->with(['projects', 'schedules.response', 'schedules.projects'])
            ->whereIn('status', InquiryStatus::open())->where('status', '!=', InquiryStatus::ForRefund)
            ->has('schedules')->orderBy('id')->get()
            ->filter(fn (Inquiry $inquiry): bool => ScheduleService::waiting($inquiry) !== null && ! ScheduleService::lapsed($inquiry))
            ->map(fn (Inquiry $inquiry): array => ['reference' => $inquiry->reference, 'title' => $inquiry->title()])
            ->all());
    }

    /**
     * The dates of one inquiry, for the window that approves them.
     *
     * @return array<string, mixed>|null
     */
    private static function schedule(Client $client, mixed $reference): ?array
    {
        $inquiry = is_string($reference) ? $client->inquiries()->with(ScheduleService::LOAD)->firstWhere('reference', $reference) : null;
        $schedule = $inquiry?->latestSchedule();

        if ($inquiry === null || $schedule === null) {
            return null;
        }

        $approved = $inquiry->approvedSchedule();
        // The dates in force while newer ones wait. Why they changed is for the staff.
        $before = $approved === null || $approved->is($schedule) ? null : $approved;
        $answer = $schedule->response;
        $rows = [
            [$inquiry->delivery_method === DeliveryMethod::Pickup ? 'Pickup' : 'Delivery', VisitCalendar::span($schedule->delivery_starts_at, $schedule->delivery_ends_at), $before === null ? null : VisitCalendar::span($before->delivery_starts_at, $before->delivery_ends_at)],
            ...$schedule->projects->map(function (ScheduleProject $row) use ($before): array {
                $old = $before?->of($row->project);

                return [$row->project->name, VisitCalendar::span($row->starts_on, $row->ends_on, false), VisitCalendar::span($old?->starts_on, $old?->ends_on, false)];
            }),
            ['Target completion', VisitCalendar::day($schedule->endsOn()), VisitCalendar::day($before?->endsOn())],
        ];

        return [
            'id' => $schedule->id,
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'sent' => LocalTime::shortDay($schedule->sent_at),
            'rows' => array_map(fn (array $row): array => ['label' => $row[0], 'value' => $row[1], 'before' => $row[1] === $row[2] ? null : $row[2]], $rows),
            'is_new' => $before !== null,
            'answer' => $answer === null ? null : [
                'approved' => $answer->decision === ScheduleDecision::Approved,
                'day' => LocalTime::shortDay($answer->responded_at),
                'said' => $answer->said(),
            ],
            // Null when they can answer.
            'closed' => match (true) {
                ScheduleService::locked($inquiry) !== null => "This project is {$inquiry->status->clientLabel()}, so its dates can no longer be answered.",
                ScheduleService::lapsed($inquiry) => 'These dates passed before you answered. We will send you new ones.',
                default => null,
            },
        ];
    }

    /**
     * The site visits the client still has to confirm.
     *
     * @return list<array{id: int, reference: string, title: string, when: string}>
     */
    private static function visits(Client $client): array
    {
        return array_values(self::siteVisits($client)->open()->where('starts_at', '>', now())->orderBy('starts_at')->get()
            ->filter(fn (SiteVisit $visit): bool => $visit->state() === SiteVisitState::Waiting)
            ->map(fn (SiteVisit $visit): array => [
                'id' => $visit->id,
                'reference' => $visit->inquiry->reference,
                'title' => $visit->inquiry->title(),
                'when' => LocalTime::day($visit->starts_at).' at '.LocalTime::clock($visit->starts_at),
            ])->all());
    }

    /**
     * One site visit, for the window that confirms it.
     *
     * @return array<string, mixed>|null
     */
    private static function visit(Client $client, int $id): ?array
    {
        $visit = self::siteVisits($client)->with('inquiry.address.barangay.city.province')->whereNull('cancelled_at')->find($id);
        $answer = $visit?->response;

        return $visit === null ? null : [
            'id' => $visit->id,
            'reference' => $visit->inquiry->reference,
            'title' => $visit->inquiry->title(),
            'when' => VisitCalendar::span($visit->starts_at, $visit->ends_at),
            'where' => $visit->inquiry->address?->line(),
            'answer' => $answer === null ? null : [
                'confirmed' => $answer->decision === SiteVisitDecision::Confirmed,
                'day' => LocalTime::shortDay($answer->responded_at),
                'said' => $answer->said(),
            ],
            // Null when they can answer.
            'closed' => match ($visit->state()) {
                SiteVisitState::Visited => 'This visit is done.',
                SiteVisitState::Passed => 'This date passed before you answered. We will ask you to confirm a new one.',
                default => null,
            },
            'times' => SiteVisitRequest::startTimes(),
        ];
    }

    /** @return Builder<SiteVisit> */
    private static function siteVisits(Client $client): Builder
    {
        return SiteVisit::query()->with(['response', 'inquiry.projects'])
            ->whereHas('inquiry', fn (Builder $inquiry) => $inquiry->where('client_id', $client->id)->where('status', '!=', InquiryStatus::Cancelled));
    }

    /** Whether the calendar has anything to show, in any month. */
    private static function hasSchedules(Client $client): bool
    {
        return $client->lead?->bookings()->whereNotIn('status', [BookingStatus::Cancelled, BookingStatus::Expired])->exists()
            || $client->inquiries()->where('status', '!=', InquiryStatus::Cancelled)->where(fn ($any) => $any
                ->whereHas('siteVisits', fn ($visit) => $visit->whereNull('cancelled_at'))
                ->orWhere(fn ($planned) => $planned->where('status', '!=', InquiryStatus::ForRefund)
                    ->where(fn ($date) => $date->whereNotNull('target_date')->orHas('schedules'))))->exists();
    }
}
