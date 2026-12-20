<?php

namespace App\Queries;

use App\Enums\BookingStatus;
use App\Enums\InquiryStatus;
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

/** The visits and the target dates a staff member may see, for the calendar. Cancelled ones are left out. */
class VisitCalendar
{
    /**
     * @param  array{view: string, day: string}  $shown  What the calendar shows, which the links keep.
     * @return list<array<string, mixed>>
     */
    public function between(User $user, CarbonImmutable $from, CarbonImmutable $to, array $shown): array
    {
        $marketing = $user->can(Permission::LeadsClaim->value);

        $showroom = ShowroomBooking::query()
            ->when($marketing, fn (Builder $query) => $query->visibleTo($user), fn (Builder $query) => $query->where('sales_id', $user->id))
            ->whereNotIn('status', [BookingStatus::Cancelled, BookingStatus::Expired])
            ->whereBetween('starts_at', [$from->utc(), $to->utc()])
            ->with(['lead.client', 'lead.inquiries.staff.user', 'sales'])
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
                'reference' => $visit->inquiry()?->reference,
                'note' => 'Showroom visit'.($visit->inquiry() === null ? '' : ", {$visit->inquiry()->reference}"),
                'with' => $visit->sales?->name,
                'url' => $marketing
                    ? route('marketing.visits', ['visit' => $visit->id], absolute: false)
                    : route('sales.visits', ['visit' => $visit->id, ...$shown], absolute: false),
            ]);

        $sites = SiteVisit::query()
            ->whereIn('inquiry_id', $this->inquiries($user, $marketing)->select('id'))
            ->whereNull('cancelled_at')
            ->whereBetween('starts_at', [$from->utc(), $to->utc()])
            ->with(['inquiry.client', 'inquiry.staff.user', 'response'])
            ->get()
            ->map(fn (SiteVisit $visit): array => [
                ...$this->times($visit),
                'key' => "site-{$visit->id}",
                'kind' => 'site',
                'state' => match ($visit->state()) {
                    SiteVisitState::Visited => 'done',
                    SiteVisitState::Confirmed => $visit->canBeMarkedVisited() ? 'mark' : 'confirmed',
                    SiteVisitState::AnotherDate => 'another_date',
                    SiteVisitState::Passed => 'passed',
                    default => 'waiting',
                },
                'client' => $visit->inquiry->client->full_name,
                'reference' => $visit->inquiry->reference,
                'note' => "Site visit, {$visit->inquiry->reference}",
                'with' => $visit->inquiry->staff->map(fn ($row): string => $row->user->name)->implode(' and '),
                'url' => $this->siteUrl($user, $visit, $marketing, $shown),
            ]);

        // The date the client asked for. It has no time, so it comes first in its day.
        $targets = $this->inquiries($user, $marketing)
            ->whereIn('status', InquiryStatus::open())
            ->whereBetween('target_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->with(['client', 'projects'])
            ->get()
            ->map(fn (Inquiry $inquiry): array => [
                'day' => $inquiry->target_date?->format('Y-m-d'),
                'start' => 0,
                'minutes' => 0,
                'time' => 'Target date',
                'ends' => null,
                'key' => "target-{$inquiry->id}",
                'kind' => 'target',
                'state' => 'target',
                'client' => $inquiry->client->full_name,
                'reference' => $inquiry->reference,
                'note' => "{$inquiry->reference}, {$inquiry->title()}",
                'with' => null,
                'url' => match (true) {
                    $marketing => route('marketing.inquiries.show', $inquiry, absolute: false),
                    $user->can(Permission::QuotationsSubmit->value) => route('sales.inquiries.show', $inquiry, absolute: false),
                    default => null,
                },
            ]);

        return array_values(Collection::make([...$showroom, ...$sites, ...$targets])->sortBy([['day', 'asc'], ['start', 'asc']])->all());
    }

    /**
     * The inquiries the user can open.
     *
     * @return Builder<Inquiry>
     */
    private function inquiries(User $user, bool $marketing): Builder
    {
        return $marketing ? Inquiry::query()->visibleTo($user) : Inquiry::query()->assignedTo($user);
    }

    /** @param  array{view: string, day: string}  $shown */
    private function siteUrl(User $user, SiteVisit $visit, bool $marketing, array $shown): ?string
    {
        return match (true) {
            $marketing => route('marketing.inquiries.show', $visit->inquiry, absolute: false),
            $user->can(Permission::SiteVisitsManage->value) => route('sales.visits', ['site' => $visit->id, ...$shown], absolute: false),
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
