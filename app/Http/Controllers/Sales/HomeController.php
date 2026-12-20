<?php

namespace App\Http\Controllers\Sales;

use App\Enums\BookingStatus;
use App\Enums\QuotationState;
use App\Enums\SiteVisitState;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ChatPresenter;
use App\Http\Presenters\InquiryPresenter;
use App\Models\Conversation;
use App\Models\Inquiry;
use App\Models\ShowroomBooking;
use App\Models\SiteVisit;
use App\Models\User;
use App\Queries\SalesWork;
use App\Queries\UnreadChats;
use App\Support\LocalTime;
use App\Support\SalesStep;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The first page of the day: what waits for the sales person, and what waits for others. */
class HomeController extends Controller
{
    private const int LIST = 8;

    public function __invoke(Request $request, SalesWork $work, UnreadChats $unread): Response
    {
        $user = $request->user();
        $inquiries = $work->openInquiries($user)->with(SalesWork::STEP)->get();

        return Inertia::render('sales/home', [
            'greeting' => LocalTime::greeting(),
            'today' => LocalTime::now()->format('l, F j, Y'),
            'waiting' => [
                ...$this->visitsToAnswer($user, $work),
                ...$this->visitsToMark($user, $work),
                ...$this->visitsToMove($user, $work),
                ...$this->unread($user, $unread->byChat($user)),
                ...$this->quotationsToFix($inquiries),
            ],
            'others' => $this->others($inquiries),
            'visits' => $this->visits($user, $work),
            'total' => $inquiries->count(),
            'inquiries' => $inquiries->take(self::LIST)->map(fn (Inquiry $inquiry): array => InquiryPresenter::salesRow($inquiry))->values(),
        ]);
    }

    /** @return list<array<string, string>> */
    private function visitsToAnswer(User $user, SalesWork $work): array
    {
        return array_values($work->visitsToAnswer($user)->with(['lead.client', 'lead.owner'])->get()->map(fn (ShowroomBooking $visit): array => [
            'key' => "visit-{$visit->id}",
            'kind' => 'visit',
            'title' => "Approve {$visit->lead->client->full_name}’s showroom visit",
            'body' => LocalTime::from($visit->starts_at)->format('l, F j \a\t g:i A').'.'.($visit->lead->owner === null ? '' : " {$visit->lead->owner->name} chose you."),
            'action' => 'Review',
            'url' => route('sales.visits', ['visit' => $visit->id], absolute: false),
        ])->all());
    }

    /** @return list<array<string, string>> */
    private function visitsToMark(User $user, SalesWork $work): array
    {
        $showroom = $work->visitsToMark($user)->with(['lead.client', 'lead.inquiries.staff.user'])->get()->map(fn (ShowroomBooking $visit): array => [
            'key' => "came-{$visit->id}",
            'kind' => 'mark',
            'title' => "Did {$visit->lead->client->full_name} come at ".LocalTime::clock($visit->starts_at).'?',
            'body' => 'Showroom visit, '.($visit->inquiry()->reference ?? LocalTime::since($visit->starts_at)).'.',
            'action' => 'Mark the visit',
            'url' => route('sales.visits', ['visit' => $visit->id], absolute: false),
        ]);

        $sites = $work->siteVisitsToMark($user)->with(['inquiry.client'])->get()->map(fn (SiteVisit $visit): array => [
            'key' => "site-{$visit->id}",
            'kind' => 'mark',
            'title' => "Did you visit {$visit->inquiry->client->full_name}’s site?",
            'body' => "{$visit->inquiry->reference}, ".LocalTime::day($visit->starts_at).' at '.LocalTime::clock($visit->starts_at).'.',
            'action' => 'Mark the visit',
            'url' => route('sales.visits', ['site' => $visit->id], absolute: false),
        ]);

        return [...array_values($showroom->all()), ...array_values($sites->all())];
    }

    /** @return list<array<string, string>> */
    private function visitsToMove(User $user, SalesWork $work): array
    {
        return array_values($work->siteVisitsToMove($user)->with(['inquiry.client', 'response'])->get()->map(fn (SiteVisit $visit): array => [
            'key' => "move-{$visit->id}",
            'kind' => 'visit',
            'title' => $visit->state() === SiteVisitState::AnotherDate
                ? "{$visit->inquiry->client->full_name} asked for another site visit date"
                : "{$visit->inquiry->client->full_name} did not confirm the site visit",
            'body' => "{$visit->inquiry->reference}, ".LocalTime::day($visit->starts_at).' at '.LocalTime::clock($visit->starts_at).'.',
            'action' => 'Change date',
            'url' => route('sales.visits', ['site' => $visit->id], absolute: false),
        ])->all());
    }

    /**
     * @param  array<int, int>  $unread
     * @return list<array<string, string>>
     */
    private function unread(User $user, array $unread): array
    {
        return array_values(Conversation::query()
            ->whereKey(array_keys($unread))
            ->whereHas('members', fn ($member) => $member->where('user_id', $user->id)->whereNull('muted_at'))
            ->with(['client', 'inquiry.client', 'inquiry.projects', 'members.user', 'latestWritten.files', 'latestWritten.sender'])
            ->get()
            ->sortByDesc('latestWritten.id')
            ->take(5)
            ->map(fn (Conversation $chat): array => [
                'key' => "chat-{$chat->id}",
                'kind' => 'chat',
                'title' => ($chat->latestWritten?->sender->name ?? ChatPresenter::name($chat, $user)).' sent '.($unread[$chat->id] === 1 ? 'a message' : "{$unread[$chat->id]} messages"),
                'body' => $chat->latestWritten === null ? '' : rtrim(ChatPresenter::preview($chat->latestWritten), '.').', '.LocalTime::since($chat->latestWritten->created_at).' at '.LocalTime::clock($chat->latestWritten->created_at).'.',
                'action' => 'Reply',
                'url' => route('staff.inbox', ['chat' => $chat->id], absolute: false),
            ])
            ->all());
    }

    /**
     * Quotations the owner returned.
     *
     * @param  Collection<int, Inquiry>  $inquiries
     * @return list<array<string, string>>
     */
    private function quotationsToFix(Collection $inquiries): array
    {
        return array_values($inquiries
            ->filter(fn (Inquiry $inquiry): bool => $inquiry->latestQuotation()?->state() === QuotationState::Returned)
            ->map(function (Inquiry $inquiry): array {
                $quotation = $inquiry->latestQuotation();

                return [
                    'key' => "quotation-{$quotation?->id}",
                    'kind' => 'quotation',
                    'title' => "{$quotation?->approval?->decidedBy?->name} returned {$quotation?->name()} for {$inquiry->client->full_name}",
                    'body' => (string) $quotation?->approval?->reason,
                    'action' => 'Correct it',
                    'url' => route('sales.quotations.edit', [$inquiry, $quotation], absolute: false),
                ];
            })
            ->all());
    }

    /**
     * The steps someone else has to take.
     *
     * @param  Collection<int, Inquiry>  $inquiries
     * @return list<array<string, string>>
     */
    private function others(Collection $inquiries): array
    {
        return array_values($inquiries
            ->reject(fn (Inquiry $inquiry): bool => SalesStep::of($inquiry)->isMine)
            ->take(5)
            ->map(function (Inquiry $inquiry): array {
                $quotation = $inquiry->latestQuotation();

                [$title, $body] = match ($quotation?->state()) {
                    QuotationState::Waiting => ["Quotation {$quotation->name()} for {$inquiry->client->full_name}", 'The owner to approve. Sent '.LocalTime::since($quotation->submitted_at ?? $quotation->created_at).'.'],
                    QuotationState::WithClient => ["Quotation {$quotation->name()} for {$inquiry->client->full_name}", 'The client to decide.'.($quotation->valid_until === null ? '' : ' Valid until '.$quotation->valid_until->format('M j, Y').'.')],
                    default => ["{$inquiry->title()} for {$inquiry->client->full_name}", SalesStep::of($inquiry)->text.'.'],
                };

                return ['key' => $inquiry->reference, 'title' => $title, 'body' => $body, 'url' => route('sales.inquiries.show', $inquiry, absolute: false)];
            })
            ->all());
    }

    /** @return list<array<string, int|string>> */
    private function visits(User $user, SalesWork $work): array
    {
        $showroom = $work->showroomVisits($user)->where('status', BookingStatus::Confirmed)->where('starts_at', '>', now())
            ->with('lead.client')->limit(4)->get()
            ->map(fn (ShowroomBooking $visit): array => [
                'key' => "showroom-{$visit->id}",
                'at' => $visit->starts_at->getTimestamp(),
                'client' => $visit->lead->client->full_name,
                'when' => LocalTime::day($visit->starts_at).', '.LocalTime::clock($visit->starts_at),
                'kind' => 'Showroom visit',
                'url' => route('sales.visits', ['visit' => $visit->id], absolute: false),
            ]);

        $sites = $work->siteVisits($user)->open()->where('starts_at', '>', now())
            ->with('inquiry.client')->limit(4)->get()
            ->map(fn (SiteVisit $visit): array => [
                'key' => "site-{$visit->id}",
                'at' => $visit->starts_at->getTimestamp(),
                'client' => $visit->inquiry->client->full_name,
                'when' => LocalTime::day($visit->starts_at).', '.LocalTime::clock($visit->starts_at),
                'kind' => 'Site visit',
                'url' => route('sales.visits', ['site' => $visit->id], absolute: false),
            ]);

        return array_values(collect([...$showroom, ...$sites])->sortBy('at')->take(4)->map(fn (array $visit): array => collect($visit)->except('at')->all())->all());
    }
}
