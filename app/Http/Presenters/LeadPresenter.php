<?php

namespace App\Http\Presenters;

use App\Enums\BookingStatus;
use App\Enums\ContactType;
use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\LeadNote;
use App\Models\Message;
use App\Models\ShowroomBooking;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\PhoneNumber;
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
            $visit !== null => 'Wants to visit on '.LocalTime::day($visit->starts_at).' at '.LocalTime::clock($visit->starts_at).'. Claim the lead, then assign Sales.',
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
            'claimed' => $lead->claimed_at === null ? null : LocalTime::from($lead->claimed_at)->format('M j, Y'),
            'inquiry' => $inquiry === null ? null : ['reference' => $inquiry->reference, 'title' => $inquiry->title()],
            'source' => $lead->source->label(),
            'status' => $lead->status()->value,
            'next' => self::next($lead),
            'can_qualify' => $inquiry !== null && $inquiry->awaitsDecision(),
        ];
    }

    /**
     * What the view window of a lead shows. Needs client.contacts, client.user,
     * client.teamChat, client.inquiries with projects and conversation, owner, notes.user, and the
     * bookings with their lead, sales and responses.
     *
     * @return array<string, mixed>
     */
    public static function view(Lead $lead, User $viewer): array
    {
        $client = $lead->client;

        return [
            ...self::contact($client),
            'client_id' => $client->id,
            'company' => $client->company,
            'has_account' => $client->user_id !== null,
            'chat_id' => self::chat($lead, $viewer),
            'owner' => $lead->owner?->name,
            'owner_id' => $lead->owner_id,
            'claimed_at' => $lead->claimed_at === null ? null : LocalTime::from($lead->claimed_at)->format('M j, Y').' at '.LocalTime::clock($lead->claimed_at),
            'lost_reason' => $lead->status() === LeadStatus::Lost ? $lead->latestInquiry?->decision?->reason : null,
            'inquiries' => array_values($client->inquiries->sortByDesc('id')->map(fn (Inquiry $inquiry): array => [
                'reference' => $inquiry->reference,
                'title' => $inquiry->title(),
                'sent' => LocalTime::from($inquiry->created_at)->format('M j, Y'),
                'status' => InquiryPresenter::status($inquiry),
            ])->all()),
            'visits' => array_values($lead->bookings->map(fn (ShowroomBooking $visit): array => [
                'id' => $visit->id,
                'when' => LocalTime::day($visit->starts_at).' at '.LocalTime::clock($visit->starts_at),
                'sales' => $visit->sales?->name,
                'status' => VisitPresenter::status($visit),
            ])->all()),
            'notes' => array_values($lead->notes->sortByDesc('id')->map(fn (LeadNote $note): array => [
                'key' => "lead-{$note->id}",
                'body' => $note->body,
                'by' => $note->user?->name,
                'when' => LocalTime::ago($note->created_at),
                'team' => false,
            ])->all()),
        ];
    }

    /**
     * The chat with the client that the viewer may open. Only the lead owner
     * reads the client's own chat, and others the group chat of the newest inquiry.
     */
    public static function chat(Lead $lead, User $viewer): ?int
    {
        return $lead->isOwnedBy($viewer)
            ? $lead->client->teamChat?->id
            : $lead->client->inquiries->sortByDesc('id')->first(fn (Inquiry $inquiry): bool => $inquiry->conversation !== null)?->conversation?->id;
    }

    /**
     * Needs the client's contacts and user.
     *
     * @return array{phone: string|null, email: string|null}
     */
    public static function contact(Client $client): array
    {
        $phone = $client->contact(ContactType::Phone);

        return [
            'phone' => $phone === null ? null : PhoneNumber::display($phone),
            'email' => $client->contact(ContactType::Email) ?? $client->user?->email,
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
