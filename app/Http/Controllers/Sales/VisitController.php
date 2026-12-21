<?php

namespace App\Http\Controllers\Sales;

use App\Enums\BookingStatus;
use App\Enums\InquiryStatus;
use App\Enums\SiteVisitState;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CalendarPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Http\Requests\Sales\SiteVisitRequest;
use App\Models\Inquiry;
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

        return Inertia::render('sales/visits', [
            'calendar' => $calendar->present($request),
            'waiting' => $this->waiting($user, $work),
            'showroom' => $this->showroomVisit($user, $work, $request->integer('visit')),
            'site' => $this->siteVisit($user, $work, $request->integer('site')),
            'booking' => $request->filled('book') ? [
                'inquiries' => $this->toVisit($user, $work),
                'picked' => $request->string('book')->toString(),
            ] : null,
            'times' => SiteVisitRequest::startTimes(),
            'durations' => SiteVisitController::durations(),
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

    /**
     * The bars above the calendar: what the user still has to answer, mark or move.
     *
     * @return list<array{kind: string, id: int, title: string, text: string}>
     */
    private function waiting(User $user, SalesWork $work): array
    {
        return [
            ...$work->visitsToAnswer($user)->with('lead.client')->get()->map(fn (ShowroomBooking $visit): array => [
                'kind' => 'answer',
                'id' => $visit->id,
                'title' => "{$visit->lead->client->full_name} wants to visit the showroom.",
                'text' => $this->when($visit),
            ]),
            ...$work->visitsToMark($user)->with('lead.client')->get()->map(fn (ShowroomBooking $visit): array => [
                'kind' => 'attendance',
                'id' => $visit->id,
                'title' => "Did {$visit->lead->client->full_name} come?",
                'text' => ucfirst(LocalTime::since($visit->starts_at)).' at '.LocalTime::clock($visit->starts_at).', showroom visit',
            ]),
            ...$work->siteVisitsToMark($user)->with('inquiry.client')->get()->map(fn (SiteVisit $visit): array => [
                'kind' => 'visited',
                'id' => $visit->id,
                'title' => "Did you visit {$visit->inquiry->client->full_name}’s site?",
                'text' => ucfirst(LocalTime::since($visit->starts_at)).' at '.LocalTime::clock($visit->starts_at).", site visit, {$visit->inquiry->reference}",
            ]),
            ...$work->siteVisitsToMove($user)->with(['inquiry.client', 'response'])->get()->map(fn (SiteVisit $visit): array => [
                'kind' => 'move',
                'id' => $visit->id,
                'title' => $visit->inquiry->client->full_name.($visit->state() === SiteVisitState::AnotherDate ? ' asked for another date.' : ' did not confirm in time.'),
                'text' => 'Site visit, '.$this->when($visit),
            ]),
        ];
    }

    /**
     * The user's own showroom visit that is open in the modal.
     *
     * @return array<string, mixed>|null
     */
    private function showroomVisit(User $user, SalesWork $work, int $id): ?array
    {
        $visit = $work->showroomVisits($user)->with(['lead.client', 'lead.owner', 'lead.inquiries.staff.user'])->find($id);

        if ($visit === null) {
            return null;
        }

        $hasStarted = $visit->starts_at->isPast();
        $canAnswer = $visit->status === BookingStatus::AwaitingSales && ! $hasStarted;
        $canMark = $visit->status === BookingStatus::Confirmed && $hasStarted;

        return [
            'id' => $visit->id,
            'client' => $visit->lead->client->full_name,
            'when' => $this->when($visit),
            'status' => match (true) {
                $canAnswer => ['label' => 'Waiting for you', 'tone' => 'amber'],
                $canMark => ['label' => 'To mark', 'tone' => 'amber'],
                $visit->status === BookingStatus::Confirmed => ['label' => 'Confirmed', 'tone' => 'green'],
                $visit->status === BookingStatus::Attended => ['label' => 'Attended', 'tone' => 'green'],
                $visit->status === BookingStatus::Cancelled => ['label' => 'Cancelled', 'tone' => 'rose'],
                default => ['label' => 'Expired', 'tone' => 'slate'],
            },
            'inquiry' => $visit->inquiry()?->reference,
            'notes' => $visit->notes,
            'owner' => $visit->lead->owner?->name,
            'assigned' => $visit->assigned_at === null ? null : LocalTime::since($visit->assigned_at),
            'day' => $canAnswer ? $this->otherVisits($visit, $user) : null,
            'can_answer' => $canAnswer,
            'can_mark' => $canMark,
        ];
    }

    /**
     * The site visit of one of the user's inquiries that is open in the modal.
     *
     * @return array<string, mixed>|null
     */
    private function siteVisit(User $user, SalesWork $work, int $id): ?array
    {
        $visit = $work->siteVisits($user)->with(self::SITE)->find($id);

        if ($visit === null) {
            return null;
        }

        $needsDate = $work->siteVisitsToMove($user)->whereKey($id)->exists();

        return [
            ...SalesInquiryPresenter::visit($visit),
            'can_change' => $needsDate || SiteVisitService::isComing($visit),
            'needs_date' => $needsDate,
            'note' => match (true) {
                $visit->state() !== SiteVisitState::Waiting => null,
                $visit->inquiry->client->user_id === null => 'This client has no account. Tell them by phone, and the Records Coordinator records their answer.',
                default => "{$visit->inquiry->client->full_name} confirms this visit in their account. You are told as soon as they answer.",
            },
        ];
    }

    /**
     * The inquiries a site visit can be booked for, and what stops the others.
     *
     * @return list<array<string, mixed>>
     */
    private function toVisit(User $user, SalesWork $work): array
    {
        return array_values($work->openInquiries($user)
            ->whereIn('status', InquiryStatus::inNegotiation())
            ->with(['client', 'projects', 'address.barangay.city.province', 'siteVisits.response'])
            ->get()
            ->map(fn (Inquiry $inquiry): array => [
                'reference' => $inquiry->reference,
                'title' => $inquiry->title(),
                'client' => $inquiry->client->full_name,
                'has_account' => $inquiry->client->user_id !== null,
                'address' => $inquiry->address?->line(),
                'landmark' => $inquiry->address?->landmark,
                'pin' => $inquiry->address?->latitude === null ? null : ['lat' => (float) $inquiry->address->latitude, 'lng' => (float) $inquiry->address->longitude],
                'blocked' => match (true) {
                    $inquiry->address === null => 'It has no site address yet. Add one to the inquiry first.',
                    $inquiry->siteVisits->contains(fn (SiteVisit $visit): bool => SiteVisitService::isOpen($visit)) => 'It already has a site visit. Change its date instead.',
                    default => null,
                },
            ])->all());
    }

    private function when(ShowroomBooking|SiteVisit $visit): string
    {
        return LocalTime::day($visit->starts_at).' at '.LocalTime::clock($visit->starts_at);
    }

    private function otherVisits(ShowroomBooking $visit, User $user): string
    {
        $day = LocalTime::from($visit->starts_at);
        $others = ShowroomBooking::query()
            ->whereKeyNot($visit->id)
            ->where('sales_id', $user->id)
            ->whereIn('status', [BookingStatus::AwaitingSales, BookingStatus::Confirmed])
            ->whereBetween('starts_at', [$day->startOfDay()->utc(), $day->endOfDay()->utc()])
            ->orderBy('starts_at')
            ->get();

        return $others->isEmpty()
            ? 'No other visits'
            : 'Also '.$others->map(fn (ShowroomBooking $other): string => LocalTime::clock($other->starts_at))->implode(', ');
    }
}
