<?php

namespace App\Services;

use App\Enums\Role;
use App\Events\MarketingWorkChanged;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\ShowroomBooking;
use App\Models\User;
use App\Notifications\WorkNotice;
use App\Support\LocalTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/** Who hears about what, from the notifications table in docs/system-documentation.md. */
class WorkNotifier
{
    public function leadOpened(Lead $lead): void
    {
        MarketingWorkChanged::dispatch();

        Notification::send($this->marketing(), new WorkNotice(
            'lead.unclaimed',
            "{$lead->client->full_name} is waiting to be claimed",
            "New lead from {$lead->source->label()}. The first to claim becomes the lead owner.",
            route('marketing.leads', absolute: false),
            "lead:{$lead->id}",
        ));
    }

    public function inquiryReceived(Inquiry $inquiry, ?User $by): void
    {
        $lead = $inquiry->client->lead;

        Notification::send($this->ownerOrMarketing($lead, $by), new WorkNotice(
            'inquiry.received',
            "New inquiry from {$inquiry->client->full_name}",
            "{$inquiry->reference}, {$inquiry->title()}.",
            route('marketing.inquiries.show', $inquiry, absolute: false),
            "inquiry:{$inquiry->id}",
        ));
    }

    public function qualified(Inquiry $inquiry, User $sales, User $draftsman): void
    {
        Notification::send([$sales, $draftsman], new WorkNotice(
            'inquiry.qualified',
            "You are assigned to {$inquiry->reference}",
            "{$inquiry->title()} for {$inquiry->client->full_name}.",
            subject: "inquiry:{$inquiry->id}",
        ));

        $inquiry->client->user?->notify(new WorkNotice(
            'inquiry.qualified',
            'Your inquiry has a team',
            "{$sales->name} is your sales person and {$draftsman->name} is your draftsman for {$inquiry->title()}.",
            subject: "inquiry:{$inquiry->id}",
        ));
    }

    public function inquiryCancelled(Inquiry $inquiry, User $by): void
    {
        $people = $inquiry->staff->map->user
            ->push($inquiry->client->lead?->owner)
            ->filter(fn (?User $user): bool => $user !== null && $user->isNot($by))
            ->unique('id');

        Notification::send($people, new WorkNotice(
            'inquiry.cancelled',
            "{$inquiry->reference} was cancelled",
            "{$inquiry->title()} for {$inquiry->client->full_name}.",
            subject: "inquiry:{$inquiry->id}",
        ));

        // The reason is Marketing's own and the client never sees it.
        $inquiry->client->user?->notify(new WorkNotice(
            'inquiry.cancelled',
            'Your inquiry was cancelled',
            "{$inquiry->reference}, {$inquiry->title()}.",
            subject: "inquiry:{$inquiry->id}",
        ));
    }

    /** For a visit the client booked. One that Marketing books needs no notice to itself. */
    public function visitBooked(ShowroomBooking $booking, User $by): void
    {
        Notification::send($this->ownerOrMarketing($booking->lead, $by), new WorkNotice(
            'visit.booked',
            "{$booking->lead->client->full_name} booked a showroom visit",
            $this->when($booking).'.',
            $this->visitsUrl($booking),
            "booking:{$booking->id}",
        ));
    }

    public function visitAssigned(ShowroomBooking $booking): void
    {
        $booking->sales?->notify(new WorkNotice(
            'visit.assigned',
            "Showroom visit with {$booking->lead->client->full_name}",
            $this->when($booking).'. Approve or decline it.',
            subject: "booking:{$booking->id}",
        ));
    }

    public function visitChanged(ShowroomBooking $booking, User $by, string $reason): void
    {
        $this->visitUpdate($booking, $by, 'visit.changed', 'Showroom visit moved', 'Now on '.$this->when($booking).". {$reason}");
    }

    public function visitCancelled(ShowroomBooking $booking, User $by, string $reason): void
    {
        $this->visitUpdate($booking, $by, 'visit.cancelled', 'Showroom visit cancelled', $this->when($booking).". {$reason}");
    }

    public function holidayOnVisit(ShowroomBooking $booking, string $holiday): void
    {
        Notification::send($this->ownerOrMarketing($booking->lead), new WorkNotice(
            'visit.holiday',
            "The showroom is closed on {$booking->lead->client->full_name}’s visit",
            $this->when($booking)." is now a holiday, {$holiday}. Move the visit to another day.",
            $this->visitsUrl($booking),
            "booking:{$booking->id}",
        ));
    }

    /** @return Collection<int, User> */
    public function marketing(): Collection
    {
        return User::role(Role::Marketing->value)->active()->get();
    }

    /** @return Collection<int, User> */
    public function ownerOrMarketing(?Lead $lead, ?User $except = null): Collection
    {
        $people = $lead?->owner !== null ? collect([$lead->owner]) : $this->marketing();

        return $people->reject(fn (User $user): bool => $except !== null && $user->is($except))->values();
    }

    private function visitUpdate(ShowroomBooking $booking, User $by, string $kind, string $title, string $body): void
    {
        $staff = collect([$booking->lead->owner, $booking->sales])
            ->filter(fn (?User $user): bool => $user !== null && $user->isNot($by));

        Notification::send($staff, new WorkNotice(
            $kind,
            "{$title}: {$booking->lead->client->full_name}",
            $body,
            subject: "booking:{$booking->id}",
        ));

        $client = $booking->lead->client->user;

        if ($client !== null && $client->isNot($by)) {
            $client->notify(new WorkNotice($kind, $title, $body, subject: "booking:{$booking->id}"));
        }
    }

    private function when(ShowroomBooking $booking): string
    {
        return LocalTime::day($booking->starts_at).', '.LocalTime::clock($booking->starts_at);
    }

    private function visitsUrl(ShowroomBooking $booking): string
    {
        return route('marketing.visits', ['visit' => $booking->id], absolute: false);
    }
}
