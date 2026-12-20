<?php

namespace App\Queries;

use App\Enums\BookingStatus;
use App\Enums\Permission;
use App\Enums\SiteVisitState;
use App\Models\Inquiry;
use App\Models\ShowroomBooking;
use App\Models\SiteVisit;
use App\Models\User;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The showroom and site visits a staff member may see, for the calendar. Cancelled ones are left out. */
class VisitCalendar
{
    /** @return list<array<string, mixed>> */
    public function between(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $marketing = $user->can(Permission::LeadsClaim->value);

        $showroom = ShowroomBooking::query()
            ->when($marketing, fn (Builder $query) => $query->visibleTo($user), fn (Builder $query) => $query->where('sales_id', $user->id))
            ->whereNotIn('status', [BookingStatus::Cancelled, BookingStatus::Expired])
            ->whereBetween('starts_at', [$from->utc(), $to->utc()])
            ->with(['lead.client', 'lead.latestInquiry', 'sales'])
            ->get()
            ->map(fn (ShowroomBooking $visit): array => [
                ...$this->times($visit),
                'key' => "showroom-{$visit->id}",
                'kind' => 'showroom',
                'state' => match (true) {
                    $visit->status === BookingStatus::Attended => 'done',
                    $visit->status === BookingStatus::Confirmed => $visit->starts_at->isPast() ? 'mark' : 'confirmed',
                    default => 'waiting',
                },
                'client' => $visit->lead->client->full_name,
                'note' => 'Showroom visit'.($visit->lead->latestInquiry === null ? '' : ", {$visit->lead->latestInquiry->reference}"),
                'with' => $visit->sales?->name,
                'url' => $marketing
                    ? route('marketing.visits', ['visit' => $visit->id], absolute: false)
                    : route('sales.visits', ['visit' => $visit->id, 'day' => LocalTime::from($visit->starts_at)->format('Y-m-d')], absolute: false),
            ]);

        $sites = SiteVisit::query()
            ->whereHas('inquiry', fn (Builder $inquiry) => $marketing
                ? $inquiry->whereHas('lead', fn (Builder $lead) => $lead->where('owner_id', $user->id))
                : $inquiry->whereHas('staff', fn (Builder $row) => $row->where('user_id', $user->id)))
            ->whereNull('cancelled_at')
            ->whereBetween('starts_at', [$from->utc(), $to->utc()])
            ->with(['inquiry.client', 'inquiry.staff.user', 'response'])
            ->get()
            ->reject(fn (SiteVisit $visit): bool => $visit->state() === SiteVisitState::Passed)
            ->map(fn (SiteVisit $visit): array => [
                ...$this->times($visit),
                'key' => "site-{$visit->id}",
                'kind' => 'site',
                'state' => match (true) {
                    $visit->state() === SiteVisitState::Visited => 'done',
                    $visit->canBeMarkedVisited() => 'mark',
                    $visit->state() === SiteVisitState::Confirmed => 'confirmed',
                    default => 'waiting',
                },
                'client' => $visit->inquiry->client->full_name,
                'note' => "Site visit, {$visit->inquiry->reference}",
                'with' => $visit->inquiry->staff->map(fn ($row): string => $row->user->name)->implode(' and '),
                'url' => $this->siteUrl($user, $visit, $visit->inquiry, $marketing),
            ]);

        return array_values(Collection::make([...$showroom, ...$sites])->sortBy([['day', 'asc'], ['start', 'asc']])->all());
    }

    private function siteUrl(User $user, SiteVisit $visit, Inquiry $inquiry, bool $marketing): ?string
    {
        return match (true) {
            $marketing => route('marketing.inquiries.show', $inquiry, absolute: false),
            $user->can(Permission::SiteVisitsManage->value) => route('sales.visits', ['site' => $visit->id, 'day' => LocalTime::from($visit->starts_at)->format('Y-m-d')], absolute: false),
            default => null,
        };
    }

    /** @return array{day: string, start: int, minutes: int, time: string, ends: string} */
    private function times(ShowroomBooking|SiteVisit $visit): array
    {
        $local = LocalTime::from($visit->starts_at);

        return [
            'day' => $local->format('Y-m-d'),
            'start' => $local->hour * 60 + $local->minute,
            'minutes' => (int) $visit->starts_at->diffInMinutes($visit->ends_at),
            'time' => $local->format('g:i A'),
            'ends' => LocalTime::clock($visit->ends_at),
        ];
    }
}
