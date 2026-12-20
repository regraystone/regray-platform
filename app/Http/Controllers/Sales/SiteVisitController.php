<?php

namespace App\Http\Controllers\Sales;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\SiteVisitRequest;
use App\Models\Inquiry;
use App\Models\SiteVisit;
use App\Queries\SalesWork;
use App\Services\SiteVisitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Booking and changing visits to the client's site. */
class SiteVisitController extends Controller
{
    public function create(Request $request, SalesWork $work): Response
    {
        $inquiries = $work->openInquiries($request->user())
            ->whereIn('status', InquiryStatus::inNegotiation())
            ->with(['client', 'projects', 'address.barangay.city.province', 'siteVisits.response'])
            ->get();

        return Inertia::render('sales/book-site-visit', [
            'inquiries' => $inquiries->map(fn (Inquiry $inquiry): array => [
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
            ]),
            'picked' => $request->string('inquiry')->toString() ?: null,
            'times' => SiteVisitRequest::startTimes(),
            'durations' => self::durations(),
        ]);
    }

    public function store(SiteVisitRequest $request, Inquiry $inquiry, SiteVisitService $visits): RedirectResponse
    {
        Gate::authorize('visitSite', $inquiry);
        $visit = $visits->book($inquiry, $request->user(), $request->startsAt(), $request->integer('minutes'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'The site visit is booked. It goes ahead once the client confirms it.']);

        return to_route('sales.visits', ['site' => $visit->id, 'day' => $request->string('date')->toString()]);
    }

    public function update(SiteVisitRequest $request, SiteVisit $siteVisit, SiteVisitService $visits): RedirectResponse
    {
        Gate::authorize('visitSite', $siteVisit->inquiry);
        $visits->move($siteVisit, $request->user(), $request->startsAt(), $request->integer('minutes'), (string) $request->validated('reason'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'The site visit is moved. The client confirms the new date.']);

        return back();
    }

    public function cancel(Request $request, SiteVisit $siteVisit, SiteVisitService $visits): RedirectResponse
    {
        Gate::authorize('visitSite', $siteVisit->inquiry);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $visits->cancel($siteVisit, $request->user(), $data['reason']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'The site visit is cancelled, and everyone has been told.']);

        return back();
    }

    public function visited(Request $request, SiteVisit $siteVisit, SiteVisitService $visits): RedirectResponse
    {
        Gate::authorize('visitSite', $siteVisit->inquiry);
        $visits->markVisited($siteVisit, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "The site visit for {$siteVisit->inquiry->reference} is marked."]);

        return back();
    }

    /** @return list<array{value: string, label: string}> */
    public static function durations(): array
    {
        return array_map(fn (int $minutes): array => [
            'value' => (string) $minutes,
            'label' => $minutes === 60 ? '1 hour' : rtrim(rtrim(number_format($minutes / 60, 1), '0'), '.').' hours',
        ], SiteVisitService::DURATIONS);
    }
}
