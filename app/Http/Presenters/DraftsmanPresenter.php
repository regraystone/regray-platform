<?php

namespace App\Http\Presenters;

use App\Enums\QuotationState;
use App\Enums\Role;
use App\Enums\SiteVisitState;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\SiteVisit;
use App\Models\User;
use App\Queries\SalesWork;
use App\Support\LocalTime;
use App\Support\SalesStep;

/** What a draftsman reads: their inquiries, where each is, and their site visits. */
class DraftsmanPresenter
{
    /** What a row and a visit read. */
    public const array LOAD = [...SalesWork::STEP, 'conversation.members', 'address.barangay.city.province'];

    /** What a site visit reads. */
    public const array VISIT = ['response', 'bookedBy', 'inquiry.client', 'inquiry.projects', 'inquiry.staff.user', 'inquiry.conversation.members', 'inquiry.address.barangay.city.province'];

    /**
     * One of their inquiries in the list. Needs LOAD.
     *
     * @return array<string, mixed>
     */
    public static function row(Inquiry $inquiry, User $user, int $unread): array
    {
        $next = self::nextStep($inquiry, $unread);

        return [
            'reference' => $inquiry->reference,
            'client' => $inquiry->client->full_name,
            'title' => $inquiry->title(),
            'where' => self::where($inquiry),
            'status' => InquiryPresenter::status($inquiry),
            'next' => $next,
            'unread' => $unread,
            'url' => route('draftsman.inquiries.show', $inquiry, absolute: false),
            'chat_url' => self::chatUrl($inquiry, $user),
        ];
    }

    /**
     * A site visit they go to with Sales. Needs VISIT.
     *
     * @return array<string, mixed>
     */
    public static function visit(SiteVisit $visit, User $user): array
    {
        $inquiry = $visit->inquiry;
        $local = LocalTime::from($visit->starts_at);
        $state = $visit->state();
        $address = $inquiry->address;

        return [
            'id' => $visit->id,
            'reference' => $inquiry->reference,
            'client' => $inquiry->client->full_name,
            'month' => strtoupper($local->format('M')),
            'day' => $local->format('j'),
            'when' => LocalTime::day($visit->starts_at).' at '.LocalTime::clock($visit->starts_at).', '.self::length($visit),
            'status' => ['label' => $state->label(), 'tone' => $state->tone()],
            'state' => match ($state) {
                SiteVisitState::Confirmed => 'Confirmed by the client',
                SiteVisitState::Waiting => 'Waiting for the client to confirm',
                SiteVisitState::AnotherDate => 'The client asked for another date. Sales picks a new one',
                SiteVisitState::Passed => 'The client did not confirm in time',
                SiteVisitState::Visited => 'Done',
                SiteVisitState::Cancelled => 'Cancelled',
            },
            'reason' => $visit->response?->reason,
            'sales' => $inquiry->assigned(Role::Sales)?->name,
            'address' => $address?->line(),
            'map' => match (true) {
                $address === null => null,
                $address->latitude !== null && $address->longitude !== null => "https://www.google.com/maps/search/?api=1&query={$address->latitude},{$address->longitude}",
                default => 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($address->line()),
            },
            'pinned' => $address?->latitude !== null && $address->longitude !== null,
            'projects' => $inquiry->projects->map(fn (InquiryProject $project): string => $project->name)->join(', '),
            'url' => route('draftsman.inquiries.show', $inquiry, absolute: false),
            'chat_url' => self::chatUrl($inquiry, $user),
        ];
    }

    /** Where the inquiry is now, from the draftsman's side. Needs LOAD. */
    public static function where(Inquiry $inquiry): string
    {
        $visit = self::comingVisit($inquiry);

        if ($visit !== null) {
            return 'Site visit '.LocalTime::shortDay($visit->starts_at);
        }

        $quotation = $inquiry->latestQuotation();

        $text = match ($quotation?->state()) {
            QuotationState::Waiting => "{$quotation->name()} waiting for the owner",
            QuotationState::Returned => "{$quotation->name()} back with Sales",
            QuotationState::WithClient => 'Quoted '.LocalTime::shortDay($quotation->approval->decided_at ?? $quotation->created_at),
            default => null,
        };

        if ($text !== null) {
            return $text;
        }

        $step = SalesStep::of($inquiry);

        // Sales' own steps read as theirs.
        return $step->isMine ? 'Sales to '.lcfirst($step->text) : $step->text;
    }

    /**
     * What the draftsman does next, and whether it is theirs to do now.
     *
     * @return array{text: string, mine: bool}
     */
    public static function nextStep(Inquiry $inquiry, int $unread): array
    {
        $visit = self::comingVisit($inquiry);

        return match (true) {
            $unread > 0 => ['text' => $unread === 1 ? 'Answer a message' : "Answer {$unread} messages", 'mine' => true],
            $visit?->state() === SiteVisitState::Confirmed => ['text' => 'Measure the site', 'mine' => true],
            $visit?->state() === SiteVisitState::Waiting => ['text' => 'Wait for the client to confirm the visit', 'mine' => false],
            $visit !== null => ['text' => 'Wait for Sales to pick another date', 'mine' => false],
            default => ['text' => 'Nothing for now', 'mine' => false],
        };
    }

    /** The visit still to come, if one is booked. Reads siteVisits. */
    public static function comingVisit(Inquiry $inquiry): ?SiteVisit
    {
        return $inquiry->siteVisits
            ->filter(fn (SiteVisit $visit): bool => $visit->cancelled_at === null && $visit->visited_at === null && $visit->ends_at->isFuture())
            ->sortBy('starts_at')
            ->first();
    }

    /** Their group chat in the inbox, once they are in it. Reads conversation.members. */
    public static function chatUrl(Inquiry $inquiry, User $user): ?string
    {
        $chat = $inquiry->chatIdFor($user);

        return $chat === null ? null : route('staff.inbox', ['chat' => $chat], absolute: false);
    }

    /** "2 hours", "1.5 hours" or "45 minutes". */
    private static function length(SiteVisit $visit): string
    {
        $minutes = (int) $visit->starts_at->diffInMinutes($visit->ends_at);

        if ($minutes < 60) {
            return "{$minutes} minutes";
        }

        $hours = rtrim(rtrim(number_format($minutes / 60, 1), '0'), '.');

        return $hours.' '.($hours === '1' ? 'hour' : 'hours');
    }
}
