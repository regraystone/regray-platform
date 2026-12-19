<?php

namespace App\Http\Presenters;

use App\Enums\BookingStatus;
use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\Message;
use App\Models\ShowroomBooking;
use App\Support\LocalTime;
use Illuminate\Support\Str;

/** Leads as the Marketing pages show them. */
class LeadPresenter
{
    /** A lead with no decision this many days after it was claimed is one to follow up. */
    private const int FOLLOW_UP_DAYS = 3;

    /**
     * An unclaimed lead, with what the client asked for. Needs what
     * MarketingWork::unclaimedLeads() loads.
     *
     * @return array{id: int, name: string, since: string, source: string, label: string, detail: string}
     */
    public static function unclaimed(Lead $lead): array
    {
        $inquiry = $lead->latestInquiry;
        $visit = $lead->bookings->first();

        $detail = match (true) {
            $lead->source === LeadSource::Chat => self::firstMessage($lead),
            $inquiry !== null => self::inquirySummary($inquiry),
            $visit !== null => 'Wants to visit on '.LocalTime::day($visit->starts_at).' at '.LocalTime::clock($visit->starts_at).'.',
            default => null,
        };

        return [
            'id' => $lead->id,
            'name' => $lead->client->full_name,
            'since' => LocalTime::ago($lead->created_at),
            'source' => $lead->source->value,
            'label' => $lead->source === LeadSource::Form ? 'Inquiry' : $lead->source->label(),
            'detail' => $detail ?? 'New client.',
        ];
    }

    /**
     * One of the user's own leads, with what to do next.
     *
     * @return array<string, mixed>
     */
    public static function row(Lead $lead): array
    {
        $inquiry = $lead->latestInquiry;

        return [
            'id' => $lead->id,
            'name' => $lead->client->full_name,
            'claimed' => $lead->claimed_at === null ? null : 'Claimed '.LocalTime::since($lead->claimed_at),
            'inquiry' => $inquiry === null ? null : ['reference' => $inquiry->reference, 'title' => $inquiry->title()],
            'source' => $lead->source->label(),
            'status' => $lead->status()->value,
            'next' => self::next($lead),
        ];
    }

    /** @return array{kind: string, label: string, action: string, url: string} */
    public static function next(Lead $lead): array
    {
        $inquiry = $lead->latestInquiry;
        $visit = self::visitToAssign($lead);

        if ($inquiry === null && $visit !== null) {
            return self::step('assign', 'Assign Sales to visit', 'Assign', route('marketing.visits', ['visit' => $visit->id], absolute: false));
        }

        if ($inquiry === null) {
            return self::step('create', 'Create the inquiry', 'Create', route('marketing.inquiries.create', ['client' => $lead->client_id], absolute: false));
        }

        $page = route('marketing.inquiries.show', $inquiry, absolute: false);

        if ($lead->status() !== LeadStatus::Claimed) {
            return self::step('open', $inquiry->status->label(), 'Open', $page);
        }

        $waitingSince = $inquiry->created_at->max($lead->claimed_at ?? $inquiry->created_at);

        return $waitingSince->lt(now()->subDays(self::FOLLOW_UP_DAYS))
            ? self::step('follow', 'Follow up', 'Open', $page)
            : self::step('decide', 'Decide', 'Qualify', route('marketing.leads', ['inquiry' => $inquiry->reference], absolute: false));
    }

    public static function visitToAssign(Lead $lead): ?ShowroomBooking
    {
        return $lead->bookings->first(fn (ShowroomBooking $booking): bool => $booking->status === BookingStatus::Pending && $booking->starts_at->isFuture());
    }

    /** @return array{kind: string, label: string, action: string, url: string} */
    private static function step(string $kind, string $label, string $action, string $url): array
    {
        return ['kind' => $kind, 'label' => $label, 'action' => $action, 'url' => $url];
    }

    private static function firstMessage(Lead $lead): ?string
    {
        $body = $lead->client->teamChat?->messages()
            ->where('type', Message::TEXT)
            ->whereNotNull('body')
            ->oldest('id')
            ->value('body');

        return $body === null ? null : Str::limit($body, 100);
    }

    /** "Lobby floor and 1 more in Pasig." */
    private static function inquirySummary(Inquiry $inquiry): string
    {
        $city = $inquiry->address?->barangay->city->name;

        return $inquiry->title().($city === null ? '' : ' in '.Str::of($city)->replace('City of ', '')).'.';
    }
}
