<?php

namespace App\Queries;

use App\Enums\BookingStatus;
use App\Models\Lead;
use App\Models\ShowroomBooking;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** What is waiting for a Marketing user. The menu, Home and the pages all count from here. */
class MarketingWork
{
    public function __construct(private readonly UnreadChats $unread) {}

    /** @return Collection<int, Lead> */
    public function unclaimedLeads(): Collection
    {
        return Lead::query()
            ->unclaimed()
            ->with([
                'client.teamChat',
                'latestInquiry.projects',
                'latestInquiry.address.barangay.city',
                'bookings' => fn ($booking) => $booking->whereIn('status', BookingStatus::upcoming())->orderBy('starts_at'),
            ])
            ->latest()
            ->latest('id')
            ->get();
    }

    /**
     * Visits with no sales person: of unclaimed leads, which need claiming
     * first, and of the user's own leads.
     *
     * @return Builder<ShowroomBooking>
     */
    public function visitsToAct(User $user): Builder
    {
        return ShowroomBooking::query()
            ->visibleTo($user)
            ->where('status', BookingStatus::Pending)
            ->where('starts_at', '>', now())
            ->orderBy('starts_at');
    }

    /**
     * The visits of the user's own leads that need a sales person.
     *
     * @return Builder<ShowroomBooking>
     */
    public function visitsToAssign(User $user): Builder
    {
        return $this->visitsToAct($user)->whereHas('lead', fn (Builder $lead) => $lead->where('owner_id', $user->id));
    }

    /** @return array{leads: int, visits: int, inbox: int} */
    public function counts(User $user): array
    {
        return [
            'leads' => Lead::query()->unclaimed()->count() + $this->visitsToAssign($user)->count(),
            'visits' => $this->visitsToAct($user)->count(),
            'inbox' => $this->unread->total($user),
        ];
    }
}
