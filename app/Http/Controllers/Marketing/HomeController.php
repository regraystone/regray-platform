<?php

namespace App\Http\Controllers\Marketing;

use App\Enums\BookingStatus;
use App\Enums\InquiryDecisionType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\LeadPresenter;
use App\Http\Presenters\VisitPresenter;
use App\Models\InquiryDecision;
use App\Models\Lead;
use App\Models\ShowroomBooking;
use App\Models\User;
use App\Queries\MarketingWork;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The first page of the day: what waits for the user, and what nobody has claimed. */
class HomeController extends Controller
{
    public function __invoke(Request $request, MarketingWork $work): Response
    {
        $user = $request->user();
        $now = LocalTime::now();

        $leads = Lead::query()
            ->ownedBy($user)
            ->undecided()
            ->with([
                'client',
                'latestInquiry.projects',
                'latestInquiry.decision',
                'bookings' => fn ($booking) => $booking->where('starts_at', '>', now())->whereIn('status', BookingStatus::upcoming())->orderBy('starts_at'),
                'bookings.responses.sales',
            ])
            ->latest('claimed_at')
            ->get();

        $visits = ShowroomBooking::query()
            ->whereHas('lead', fn ($lead) => $lead->where('owner_id', $user->id))
            ->whereIn('status', BookingStatus::upcoming())
            ->where('starts_at', '>', now())
            ->with(['lead.client', 'sales'])
            ->orderBy('starts_at')
            ->limit(4)
            ->get();

        $unread = $work->unread($user);

        return Inertia::render('marketing/home', [
            'greeting' => match (true) {
                $now->hour < 12 => 'Good morning',
                $now->hour < 18 => 'Good afternoon',
                default => 'Good evening',
            },
            'today' => $now->format('l, F j, Y'),
            'waiting' => $this->waiting($user, $leads),
            'unclaimed' => $work->unclaimedLeads()->map(fn (Lead $lead): array => LeadPresenter::unclaimed($lead)),
            'visits' => $visits->map(fn (ShowroomBooking $visit): array => [
                'id' => $visit->id,
                'client' => $visit->lead->client->full_name,
                'when' => LocalTime::day($visit->starts_at).', '.LocalTime::clock($visit->starts_at),
                'sales' => $visit->sales?->name,
                'status' => $visit->status->value,
            ]),
            'leadsToday' => [
                'claimed' => Lead::query()->ownedBy($user)->where('claimed_at', '>=', $now->startOfDay()->utc())->count(),
                'qualified' => $this->decidedToday($user, InquiryDecisionType::Qualified),
                'lost' => $this->decidedToday($user, InquiryDecisionType::Lost),
                'open' => $leads->count(),
            ],
            'unread' => ['count' => array_sum($unread), 'from' => $work->unreadFrom($user)],
        ]);
    }

    /**
     * Visits with no sales person first, then leads to decide on, then leads
     * with no inquiry yet.
     *
     * @param  Collection<int, Lead>  $leads
     * @return list<array{key: string, kind: string, title: string, body: string, action: string, url: string}>
     */
    private function waiting(User $user, Collection $leads): array
    {
        $assign = [];

        $visits = ShowroomBooking::query()
            ->whereHas('lead', fn ($lead) => $lead->where('owner_id', $user->id))
            ->where('status', BookingStatus::Pending)
            ->where('starts_at', '>', now())
            ->with(['lead.client', 'responses.sales'])
            ->orderBy('starts_at')
            ->get();

        foreach ($visits as $visit) {
            $soon = VisitPresenter::soon($visit);
            $declined = VisitPresenter::declined($visit);

            $assign[] = [
                'key' => "visit-{$visit->id}",
                'kind' => 'assign',
                'title' => "{$visit->lead->client->full_name} has no sales person for ".($soon ?? LocalTime::day($visit->starts_at)),
                'body' => 'Showroom visit at '.LocalTime::clock($visit->starts_at).'.'.($declined === null ? '' : " {$declined->sales->name} declined: ".Str::lcfirst(rtrim((string) $declined->reason, '.')).'.'),
                'action' => 'Assign Sales',
                'url' => route('marketing.visits', ['visit' => $visit->id], absolute: false),
            ];
        }

        $decide = [];
        $create = [];

        foreach ($leads as $lead) {
            $next = LeadPresenter::next($lead);
            $claimed = $lead->claimed_at === null ? '' : 'Claimed '.LocalTime::since($lead->claimed_at).'.';

            if ($lead->latestInquiry !== null) {
                $decide[] = [
                    'key' => "lead-{$lead->id}",
                    'kind' => $next['kind'],
                    'title' => ($next['kind'] === 'follow' ? 'Follow up with ' : 'Decide on ').$lead->client->full_name,
                    'body' => "{$lead->latestInquiry->reference}, {$lead->latestInquiry->title()}. {$claimed}",
                    'action' => $next['action'],
                    'url' => $next['url'],
                ];
            } elseif ($next['kind'] === 'create') {
                $visit = $lead->bookings->first();

                $create[] = [
                    'key' => "lead-{$lead->id}",
                    'kind' => 'create',
                    'title' => "{$lead->client->full_name} has no inquiry yet",
                    'body' => $visit === null ? $claimed : 'They visit the showroom on '.LocalTime::from($visit->starts_at)->format('l, F j').'.',
                    'action' => 'Create inquiry',
                    'url' => $next['url'],
                ];
            }
        }

        return [...$assign, ...$decide, ...$create];
    }

    /** Counted from midnight in Manila, like the rest of the page. */
    private function decidedToday(User $user, InquiryDecisionType $decision): int
    {
        return InquiryDecision::query()
            ->where('decision', $decision)
            ->where('decided_at', '>=', LocalTime::now()->startOfDay()->utc())
            ->whereHas('inquiry.lead', fn ($lead) => $lead->where('owner_id', $user->id))
            ->count();
    }
}
