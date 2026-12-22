<?php

namespace App\Queries;

use App\Enums\BookingStatus;
use App\Enums\InquiryStatus;
use App\Enums\SiteVisitDecision;
use App\Models\Inquiry;
use App\Models\ShowroomBooking;
use App\Models\SiteVisit;
use App\Models\User;
use App\Support\PaymentLedger;
use Illuminate\Database\Eloquent\Builder;

/** What a sales person works on. The menu, Home and the pages all count from here. */
class SalesWork
{
    /** What App\Support\SalesStep reads to say what happens next. */
    public const array STEP = ['client', 'projects', 'staff.user', 'lead.owner', 'statusHistory', 'quotations.approval', 'quotations.response', 'siteVisits.response', ...PaymentLedger::LOAD];

    public function __construct(private readonly UnreadChats $unread) {}

    /** @return Builder<Inquiry> */
    public function openInquiries(User $user): Builder
    {
        return Inquiry::query()->assignedTo($user)->whereIn('status', InquiryStatus::open())->latest()->latest('id');
    }

    /**
     * Showroom visits waiting for the user to approve or decline them.
     *
     * @return Builder<ShowroomBooking>
     */
    public function visitsToAnswer(User $user): Builder
    {
        return $this->showroomVisits($user)->where('status', BookingStatus::AwaitingSales)->where('starts_at', '>', now());
    }

    /**
     * Showroom visits that have started, to mark who came.
     *
     * @return Builder<ShowroomBooking>
     */
    public function visitsToMark(User $user): Builder
    {
        return $this->showroomVisits($user)->where('status', BookingStatus::Confirmed)->where('starts_at', '<=', now());
    }

    /**
     * Confirmed site visits that have started, to mark as done.
     *
     * @return Builder<SiteVisit>
     */
    public function siteVisitsToMark(User $user): Builder
    {
        return $this->siteVisits($user)
            ->open()
            ->where('starts_at', '<=', now())
            ->whereHas('response', fn (Builder $response) => $response->where('decision', SiteVisitDecision::Confirmed));
    }

    /**
     * Site visits that need a new date: the client asked for one, or did not
     * answer in time. One that was booked again is left out.
     *
     * @return Builder<SiteVisit>
     */
    public function siteVisitsToMove(User $user): Builder
    {
        return $this->siteVisits($user)
            ->open()
            ->whereIn('id', SiteVisit::query()->selectRaw('max(id)')->groupBy('inquiry_id'))
            ->whereHas('inquiry', fn (Builder $inquiry) => $inquiry->whereIn('status', InquiryStatus::inNegotiation()))
            ->where(fn (Builder $any) => $any
                ->whereHas('response', fn (Builder $response) => $response->where('decision', SiteVisitDecision::AnotherDate))
                ->orWhere(fn (Builder $passed) => $passed->where('starts_at', '<=', now())->whereDoesntHave('response')));
    }

    /** @return Builder<ShowroomBooking> */
    public function showroomVisits(User $user): Builder
    {
        return ShowroomBooking::query()->where('sales_id', $user->id)->orderBy('starts_at');
    }

    /**
     * The site visits of the inquiries the user is assigned to.
     *
     * @return Builder<SiteVisit>
     */
    public function siteVisits(User $user): Builder
    {
        return SiteVisit::query()
            ->whereHas('inquiry', fn (Builder $inquiry) => $inquiry->whereHas('staff', fn (Builder $row) => $row->where('user_id', $user->id)))
            ->orderBy('starts_at');
    }

    /** @return array{inquiries: int, visits: int, inbox: int} */
    public function counts(User $user): array
    {
        return [
            'inquiries' => $this->openInquiries($user)->count(),
            'visits' => $this->visitsToAnswer($user)->count() + $this->visitsToMark($user)->count() + $this->siteVisitsToMark($user)->count() + $this->siteVisitsToMove($user)->count(),
            'inbox' => $this->unread->total($user),
        ];
    }
}
