<?php

namespace App\Http\Presenters;

use App\Enums\BookingDecision;
use App\Enums\BookingStatus;
use App\Models\ShowroomBooking;
use App\Models\ShowroomBookingResponse;
use App\Models\User;
use App\Support\LocalTime;

/** Showroom visits as the Marketing pages show them. Needs lead.client, lead.owner, lead.inquiries.staff.user, sales and responses. */
class VisitPresenter
{
    /** @return array<string, mixed> */
    public static function row(ShowroomBooking $visit, User $viewer): array
    {
        $whose = $visit->lead->isOwnedBy($viewer) ? 'Your lead' : "Lead of {$visit->lead->owner?->name}";
        $unclaimed = $visit->lead->owner_id === null;
        $declined = self::declined($visit);
        $inquiry = $visit->inquiry();

        return [
            'id' => $visit->id,
            'lead_id' => $visit->lead_id,
            'client' => $visit->lead->client->full_name,
            'about' => match (true) {
                $unclaimed => 'New client, booked '.LocalTime::ago($visit->created_at),
                $inquiry !== null => "{$whose}, {$inquiry->reference}",
                $visit->lead->client->user_id === null => "{$whose}, no account",
                default => $whose,
            },
            'day' => LocalTime::day($visit->starts_at),
            'time' => LocalTime::clock($visit->starts_at),
            'soon' => self::countdown($visit),
            'hint' => match (true) {
                $unclaimed => 'Claim the lead first.',
                $visit->status === BookingStatus::Pending && $declined !== null => 'Choose another sales person.',
                default => null,
            },
            'unclaimed' => $unclaimed,
            'status' => self::status($visit),
            'sales' => $visit->sales?->name,
            'since' => $visit->assigned_at === null ? null : 'since '.LocalTime::since($visit->assigned_at),
        ];
    }

    /**
     * Needs lead and responses.
     *
     * @return array{label: string, tone: string}
     */
    public static function status(ShowroomBooking $visit): array
    {
        return match (true) {
            $visit->lead->owner_id === null => ['label' => 'Unclaimed', 'tone' => 'amber'],
            $visit->status === BookingStatus::Pending && self::declined($visit) !== null => ['label' => 'Declined by Sales', 'tone' => 'rose'],
            $visit->status === BookingStatus::Pending => ['label' => 'No sales person', 'tone' => 'amber'],
            $visit->status === BookingStatus::AwaitingSales => ['label' => 'Waiting for Sales', 'tone' => 'sky'],
            $visit->status === BookingStatus::Confirmed => ['label' => 'Confirmed', 'tone' => 'green'],
            $visit->status === BookingStatus::Attended => ['label' => 'Attended', 'tone' => 'green'],
            $visit->status === BookingStatus::Cancelled => ['label' => 'Cancelled', 'tone' => 'rose'],
            default => ['label' => 'Expired', 'tone' => 'slate'],
        };
    }

    /**
     * A visit in the tables, with what its view window and its menu show. Also
     * needs lead.client with its contacts, user, teamChat and inquiries.conversation,
     * and bookedBy.
     *
     * @return array<string, mixed>
     */
    public static function listed(ShowroomBooking $visit, User $viewer): array
    {
        $client = $visit->lead->client;
        $local = LocalTime::from($visit->starts_at);

        return [
            ...self::row($visit, $viewer),
            ...LeadPresenter::contact($client),
            'client_id' => $client->id,
            'chat_id' => LeadPresenter::chat($visit->lead, $viewer),
            'date' => $local->format('Y-m-d'),
            'starts' => $local->format('H:i'),
            'full_day' => $local->format('l, M j, Y'),
            'ends' => LocalTime::clock($visit->ends_at),
            'inquiry' => $visit->inquiry()?->reference,
            'notes' => $visit->notes,
            'owner' => $visit->lead->owner?->name,
            'booked' => ($visit->bookedBy->name ?? $client->full_name).', '.LocalTime::from($visit->created_at)->format('M j, Y'),
            'answers' => array_values($visit->responses->map(fn (ShowroomBookingResponse $answer): array => [
                'id' => $answer->id,
                'name' => $answer->sales->name,
                'declined' => $answer->decision === BookingDecision::Declined,
                'when' => LocalTime::shortDay($answer->responded_at).' at '.LocalTime::clock($answer->responded_at),
                'reason' => $answer->reason,
            ])->all()),
        ];
    }

    /**
     * The visit a sales person is being picked for, or that is being changed.
     *
     * @return array<string, mixed>
     */
    public static function selected(ShowroomBooking $visit, User $viewer): array
    {
        $declined = self::declined($visit);
        $local = LocalTime::from($visit->starts_at);

        return [
            ...self::row($visit, $viewer),
            'title' => LocalTime::day($visit->starts_at).' at '.LocalTime::clock($visit->starts_at),
            'notes' => $visit->notes,
            'sales_id' => $visit->sales_id,
            'declined' => $declined === null ? null : "{$declined->sales->name} declined. ".($declined->reason === null ? '' : rtrim($declined->reason, '.').'. ').'Choose someone else.',
            'date' => $local->format('Y-m-d'),
            'starts' => $local->format('H:i'),
        ];
    }

    /** The latest answer, when it was a no to the time the visit has now. */
    public static function declined(ShowroomBooking $visit): ?ShowroomBookingResponse
    {
        $latest = $visit->responses->first();

        return $latest !== null && $latest->decision === BookingDecision::Declined && $latest->starts_at->equalTo($visit->starts_at)
            ? $latest
            : null;
    }

    /** "today" or "tomorrow", for a visit that close. */
    /** "today", "tomorrow" or "in 4 days" for a visit still ahead; null once its day has passed. */
    private static function countdown(ShowroomBooking $visit): ?string
    {
        $days = (int) LocalTime::now()->startOfDay()->diffInDays(LocalTime::from($visit->starts_at)->startOfDay());

        return match (true) {
            $days < 0 => null,
            $days === 0 => 'today',
            $days === 1 => 'tomorrow',
            default => "in {$days} days",
        };
    }

    public static function soon(ShowroomBooking $visit): ?string
    {
        $local = LocalTime::from($visit->starts_at);

        return match (true) {
            $local->isSameDay(LocalTime::now()) => 'today',
            $local->isSameDay(LocalTime::now()->addDay()) => 'tomorrow',
            default => null,
        };
    }
}
