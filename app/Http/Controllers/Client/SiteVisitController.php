<?php

namespace App\Http\Controllers\Client;

use App\Enums\SiteVisitDecision;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\SiteVisitRequest;
use App\Models\SiteVisit;
use App\Services\SiteVisitService;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Where a client confirms a visit to their site, or asks for another date. */
class SiteVisitController extends Controller
{
    public function store(Request $request, SiteVisit $siteVisit, SiteVisitService $visits): RedirectResponse
    {
        abort_unless($siteVisit->inquiry->client->user_id === $request->user()->id, 404);
        $another = 'required_if:decision,'.SiteVisitDecision::AnotherDate->value;

        $data = $request->validate([
            'decision' => ['required', Rule::enum(SiteVisitDecision::class)],
            'date' => ['nullable', $another, 'date_format:Y-m-d'],
            'time' => ['nullable', $another, Rule::in(array_column(SiteVisitRequest::startTimes(), 'value'))],
            'reason' => ['nullable', $another, 'string', 'max:500'],
        ], [
            'date.required_if' => 'Choose the date you prefer.',
            'time.required_if' => 'Choose the time you prefer.',
            'reason.required_if' => 'Tell us why you need another date.',
        ]);

        if ($data['decision'] === SiteVisitDecision::Confirmed->value) {
            $visits->respond($siteVisit, $request->user(), SiteVisitDecision::Confirmed);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Thank you. Your site visit is confirmed.']);

            return to_route('client.calendar');
        }

        $preferred = LocalTime::parse($data['date'], $data['time']);

        if ($preferred->isPast()) {
            throw ValidationException::withMessages(['date' => 'Choose a time that has not passed yet.']);
        }

        $visits->respond($siteVisit, $request->user(), SiteVisitDecision::AnotherDate, $data['reason'], preferred: $preferred);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Thank you. We will ask you to confirm a new date.']);

        return to_route('client.calendar');
    }
}
