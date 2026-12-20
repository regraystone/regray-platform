<?php

namespace App\Http\Controllers\Sales;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CalendarPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Http\Requests\Sales\SiteVisitRequest;
use App\Models\ShowroomBooking;
use App\Models\SiteVisit;
use App\Models\User;
use App\Queries\SalesWork;
use App\Services\ShowroomBookingService;
use App\Services\SiteVisitService;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** A sales person's calendar: their visits, and the target dates of their inquiries. */
class VisitController extends Controller
{
    private const array SITE = ['inquiry.client', 'inquiry.staff.user', 'inquiry.address.barangay.city.province', 'response'];

    public function index(Request $request, SalesWork $work, CalendarPresenter $calendar): Response
    {
        $user = $request->user();
        $toMove = $work->siteVisitsToMove($user)->pluck('id');

        return Inertia::render('sales/visits', [
            'calendar' => $calendar->present($request),
            'answer' => $work->visitsToAnswer($user)->with(['lead.client', 'lead.owner', 'lead.inquiries.staff.user'])->get()
                ->map(fn (ShowroomBooking $visit): array => $this->toAnswer($visit, $user)),
            'mark' => [
                ...$work->visitsToMark($user)->with(['lead.client'])->get()->map(fn (ShowroomBooking $visit): array => [
                    'id' => $visit->id,
                    'kind' => 'showroom',
                    'client' => $visit->lead->client->full_name,
                    'when' => ucfirst(LocalTime::since($visit->starts_at)).' at '.LocalTime::clock($visit->starts_at).', showroom visit',
                ]),
                ...$work->siteVisitsToMark($user)->with('inquiry.client')->get()->map(fn (SiteVisit $visit): array => [
                    'id' => $visit->id,
                    'kind' => 'site',
                    'client' => $visit->inquiry->client->full_name,
                    'when' => ucfirst(LocalTime::since($visit->starts_at)).' at '.LocalTime::clock($visit->starts_at).", site visit, {$visit->inquiry->reference}",
                ]),
            ],
            // Ones on their way, and ones that need a new date.
            'sites' => $work->siteVisits($user)->open()->with(self::SITE)->get()
                ->filter(fn (SiteVisit $visit): bool => $toMove->contains($visit->id) || SiteVisitService::isComing($visit))
                ->map(fn (SiteVisit $visit): array => [...SalesInquiryPresenter::visit($visit), 'can_change' => true])
                ->values(),
            'next' => $work->showroomVisits($user)->where('status', BookingStatus::Confirmed)->where('starts_at', '>', now())->with(['lead.client', 'lead.inquiries.staff.user'])->limit(5)->get()
                ->map(fn (ShowroomBooking $visit): array => [
                    'id' => $visit->id,
                    'client' => $visit->lead->client->full_name,
                    'when' => LocalTime::day($visit->starts_at).' at '.LocalTime::clock($visit->starts_at),
                    'note' => 'Showroom visit'.($visit->inquiry() === null ? '' : ", {$visit->inquiry()->reference}"),
                ]),
            'times' => SiteVisitRequest::startTimes(),
            'durations' => SiteVisitController::durations(),
            'selected' => ['visit' => $request->integer('visit') ?: null, 'site' => $request->integer('site') ?: null],
        ]);
    }

    public function approve(Request $request, ShowroomBooking $booking, ShowroomBookingService $visits): RedirectResponse
    {
        Gate::authorize('confirm', $booking);
        $visits->approve($booking, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$booking->lead->client->full_name}’s visit is confirmed, and they have been told."]);

        return back();
    }

    public function decline(Request $request, ShowroomBooking $booking, ShowroomBookingService $visits): RedirectResponse
    {
        Gate::authorize('confirm', $booking);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $visits->decline($booking, $request->user(), $data['reason']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'The visit is back with '.($booking->lead->owner->name ?? 'Marketing').'.']);

        return to_route('sales.visits');
    }

    public function attendance(Request $request, ShowroomBooking $booking, ShowroomBookingService $visits): RedirectResponse
    {
        Gate::authorize('attend', $booking);
        $data = $request->validate(['came' => ['required', 'boolean']]);
        $visits->markAttended($booking, $request->user(), (bool) $data['came']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'The visit is marked.']);

        return back();
    }

    /** @return array<string, mixed> */
    private function toAnswer(ShowroomBooking $visit, User $user): array
    {
        $day = LocalTime::from($visit->starts_at);
        $others = ShowroomBooking::query()
            ->whereKeyNot($visit->id)
            ->where('sales_id', $user->id)
            ->whereIn('status', [BookingStatus::AwaitingSales, BookingStatus::Confirmed])
            ->whereBetween('starts_at', [$day->startOfDay()->utc(), $day->endOfDay()->utc()])
            ->orderBy('starts_at')
            ->get();

        return [
            'id' => $visit->id,
            'client' => $visit->lead->client->full_name,
            'when' => LocalTime::day($visit->starts_at).' at '.LocalTime::clock($visit->starts_at),
            'inquiry' => $visit->inquiry()?->reference,
            'notes' => $visit->notes,
            'owner' => $visit->lead->owner?->name,
            'assigned' => $visit->assigned_at === null ? null : LocalTime::since($visit->assigned_at),
            'day' => $others->isEmpty()
                ? 'No other visits'
                : 'Also '.$others->map(fn (ShowroomBooking $other): string => LocalTime::clock($other->starts_at))->implode(', '),
        ];
    }
}
