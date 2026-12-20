<?php

namespace App\Http\Presenters;

use App\Enums\BookingDecision;
use App\Enums\BookingStatus;
use App\Models\ShowroomBooking;
use App\Models\ShowroomBookingResponse;
use App\Support\LocalTime;

/** Showroom visits as the Marketing pages show them. Needs lead.client, lead.inquiries.staff.user, sales and responses. */
class VisitPresenter
{
    /** @return array<string, mixed> */
    public static function row(ShowroomBooking $visit): array
    {
        $unclaimed = $visit->lead->owner_id === null;
        $declined = self::declined($visit);
        $inquiry = $visit->inquiry();

        return [
            'id' => $visit->id,
            'lead_id' => $visit->lead_id,
            'client' => $visit->lead->client->full_name,
            'about' => match (true) {
                $unclaimed => 'New client, booked '.LocalTime::ago($visit->created_at),
                $inquiry !== null => "Your lead, {$inquiry->reference}",
                $visit->lead->client->user_id === null => 'Your lead, no account',
                default => 'Your lead',
            },
            'day' => LocalTime::day($visit->starts_at),
            'time' => LocalTime::clock($visit->starts_at),
            'soon' => self::soon($visit),
            'unclaimed' => $unclaimed,
            'status' => match (true) {
                $unclaimed => ['label' => 'Unclaimed', 'tone' => 'amber'],
                $visit->status === BookingStatus::Pending && $declined !== null => ['label' => 'Declined by Sales', 'tone' => 'rose'],
                $visit->status === BookingStatus::Pending => ['label' => 'No sales person', 'tone' => 'amber'],
                $visit->status === BookingStatus::AwaitingSales => ['label' => 'Waiting for Sales', 'tone' => 'sky'],
                $visit->status === BookingStatus::Confirmed => ['label' => 'Confirmed', 'tone' => 'green'],
                $visit->status === BookingStatus::Attended => ['label' => 'Attended', 'tone' => 'green'],
                $visit->status === BookingStatus::Cancelled => ['label' => 'Cancelled', 'tone' => 'rose'],
                default => ['label' => 'Expired', 'tone' => 'slate'],
            },
            'sales' => $visit->sales?->name,
            'since' => $visit->assigned_at === null ? null : 'since '.LocalTime::since($visit->assigned_at),
        ];
    }

    /**
     * The visit a sales person is being picked for, or that is being changed.
     *
     * @return array<string, mixed>
     */
    public static function selected(ShowroomBooking $visit): array
    {
        $declined = self::declined($visit);
        $local = LocalTime::from($visit->starts_at);

        return [
            ...self::row($visit),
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
