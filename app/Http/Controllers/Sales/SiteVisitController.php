<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\SiteVisitRequest;
use App\Models\Inquiry;
use App\Models\SiteVisit;
use App\Services\SiteVisitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** Booking and changing visits to the client's site. */
class SiteVisitController extends Controller
{
    public function store(SiteVisitRequest $request, Inquiry $inquiry, SiteVisitService $visits): RedirectResponse
    {
        Gate::authorize('visitSite', $inquiry);
        $visits->book($inquiry, $request->user(), $request->startsAt(), $request->integer('minutes'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'The site visit is booked. It goes ahead once the client confirms it.']);

        return to_route('sales.visits', ['day' => $request->string('date')->toString()]);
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
