<?php

namespace App\Http\Presenters;

use App\Enums\InquiryStatus;
use App\Models\AuditLog;
use App\Models\Inquiry;
use App\Models\Installer;
use App\Models\InstallerAssignment;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** The installers the coordinator can assign, and where each is booked. */
class InstallerPresenter
{
    /** What the page of one installer reads of an inquiry. */
    private const array WORK = [
        'assignedBy', 'inquiry.client', 'inquiry.address.barangay.city', 'inquiry.projects.items.product.images.file',
        'inquiry.quotations.response', 'inquiry.quotations.letters', 'inquiry.installerAssignments.installer',
    ];

    /** The days its schedule shows: six weeks, from a Monday. */
    private const int DAYS = 42;

    /** How many of the latest changes the page shows. */
    private const int CHANGES = 6;

    /**
     * The open work each installer is booked on, other than this inquiry's.
     * The work with dates comes first.
     *
     * @param  array<int, int>  $installers
     * @return Collection<int, Collection<int, InstallerAssignment>>
     */
    public static function bookings(array $installers, ?Inquiry $except = null): Collection
    {
        return Collection::make(InstallerAssignment::query()->booked()
            ->whereIn('installer_id', $installers)
            ->when($except !== null, fn ($query) => $query->where('inquiry_id', '!=', $except?->id))
            ->with('inquiry.projects')
            ->orderByRaw('starts_on asc nulls last')->orderBy('id')
            ->get()->all())
            ->groupBy('installer_id');
    }

    /**
     * The installer list.
     *
     * @param  Collection<int, Installer>  $installers
     * @return list<array<string, mixed>>
     */
    public static function rows(Collection $installers): array
    {
        $bookings = self::bookings($installers->map(fn (Installer $installer): int => $installer->id)->values()->all());

        return array_values($installers->map(fn (Installer $installer): array => self::row($installer, $bookings->get($installer->id, collect())))->all());
    }

    /**
     * One installer: their schedule from the week of a day, or from this week,
     * their work and what changed.
     *
     * @return array<string, mixed>
     */
    public static function of(Installer $installer, ?string $week = null): array
    {
        $assignments = Collection::make($installer->assignments()->with(self::WORK)->orderByRaw('starts_on asc nulls last')->orderBy('id')->get()->all());
        $open = $assignments->filter(fn (InstallerAssignment $one): bool => $one->removed_at === null && in_array($one->inquiry->status, InquiryStatus::open(), true))->values();
        $past = $assignments->reject(fn (InstallerAssignment $one): bool => $open->contains($one))->sortByDesc('id')->values();
        $finished = $past->filter(fn (InstallerAssignment $one): bool => $one->removed_at === null && $one->inquiry->status === InquiryStatus::Completed)->values();
        $working = self::working($open);
        $free = self::freeFrom($open);
        $undated = $open->first(fn (InstallerAssignment $one): bool => $one->starts_on === null && $one->inquiry->target_date !== null);
        $since = LocalTime::from($installer->created_at)->format('M Y');
        $logs = AuditLog::query()->where('subject_type', $installer->getMorphClass())->where('subject_id', $installer->id)->with(['user', 'values', 'subject'])->latest('id')->get();
        $references = $open->map(fn (InstallerAssignment $one): string => $one->inquiry->reference);

        return [
            ...self::row($installer, $open),
            'since' => $since,
            'facts' => [
                match (true) {
                    ! $installer->is_active => ['label' => 'Today', 'value' => 'Inactive', 'note' => 'Reactivate them to assign them again'],
                    $working !== null => ['label' => 'Today', 'value' => "On {$working->inquiry->reference}", 'note' => "{$working->inquiry->title()}, until {$working->ends_on?->format('M j')}"],
                    default => ['label' => 'Today', 'value' => 'Free', 'note' => 'No work today'],
                },
                [
                    'label' => 'Next free',
                    'value' => $installer->is_active ? self::nextFree($open) : '—',
                    'note' => $free !== null && $undated !== null ? "Until about {$undated->inquiry->target_date?->format('M j')}" : '',
                ],
                ['label' => 'Open work', 'value' => self::inquiries($open->count()), 'note' => $references->count() > 3 ? $references->take(3)->join(', ').' and more' : $references->join(', ', ' and ')],
                ['label' => 'Finished', 'value' => self::inquiries($finished->count()), 'note' => "Since {$since}"],
            ],
            'schedule' => self::schedule($open, $finished, $week),
            'assigned' => $open->map(fn (InstallerAssignment $one): array => [
                'reference' => $one->inquiry->reference,
                'title' => $one->inquiry->title(),
                'client' => $one->inquiry->client->full_name,
                'photo' => $one->inquiry->projects->map(QuotationPresenter::photo(...))->filter()->first(),
                'status' => InquiryPresenter::status($one->inquiry),
                'dates' => self::dates($one) ?? ($one->inquiry->target_date === null ? 'Not set' : 'Not set, target '.$one->inquiry->target_date->format('M j')),
                'projects' => $one->inquiry->projects->count(),
                'site' => $one->inquiry->address?->barangay->city->name,
                'quotation' => self::quotation($one->inquiry),
            ])->all(),
            'past' => $past->map(self::past(...))->all(),
            'details' => [
                'added' => LocalTime::shortDay($installer->created_at),
                'added_by' => $logs->firstWhere('event', 'installer.added')?->user?->name,
            ],
            'changes' => self::changes($assignments, $logs),
        ];
    }

    /** "Jan 4 to 14", once the Project Coordinator sets them. */
    public static function dates(InstallerAssignment $one): ?string
    {
        if ($one->starts_on === null || $one->ends_on === null) {
            return null;
        }

        return $one->starts_on->format('M j').' to '.($one->starts_on->isSameMonth($one->ends_on) ? $one->ends_on->format('j') : $one->ends_on->format('M j'));
    }

    /** Its dates, or its order's target date until those are set. */
    public static function when(InstallerAssignment $one): string
    {
        return self::dates($one) ?? ($one->inquiry->target_date === null ? 'No dates yet' : 'Target '.$one->inquiry->target_date->format('M j').', no dates yet');
    }

    /**
     * @param  Collection<int, InstallerAssignment>  $open
     * @return array<string, mixed>
     */
    private static function row(Installer $installer, Collection $open): array
    {
        $working = self::working($open);
        $first = $working ?? $open->first();

        return [
            'id' => $installer->id,
            'name' => $installer->name,
            'phone' => $installer->phone,
            'phone_display' => $installer->phone === null ? null : PhoneNumber::display($installer->phone),
            'active' => $installer->is_active,
            'availability' => match (true) {
                ! $installer->is_active => ['label' => 'Inactive', 'tone' => 'slate'],
                $working !== null => ['label' => 'Working', 'tone' => 'sky'],
                $first !== null => ['label' => 'Booked', 'tone' => 'amber'],
                default => ['label' => 'Free', 'tone' => 'green'],
            },
            'booked_on' => $first === null ? null : [
                'title' => "{$first->inquiry->reference}, {$first->inquiry->title()}",
                'note' => $open->count() === 1 ? self::when($first) : 'and '.($open->count() - 1).' more '.($open->count() === 2 ? 'inquiry' : 'inquiries'),
            ],
            'next_free' => $installer->is_active ? self::nextFree($open) : null,
            // What has to go to someone else before they are deactivated.
            'work' => $open->map(fn (InstallerAssignment $one): array => [
                'reference' => $one->inquiry->reference,
                'title' => $one->inquiry->title(),
                'when' => self::when($one),
            ])->values()->all(),
        ];
    }

    /** Dates are plain days, so today is one too. */
    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(LocalTime::now()->toDateString());
    }

    /** @param  Collection<int, InstallerAssignment>  $open */
    private static function working(Collection $open): ?InstallerAssignment
    {
        $today = self::today();

        return $open->first(fn (InstallerAssignment $one): bool => $one->starts_on !== null && $one->ends_on !== null && $one->starts_on->lte($today) && $one->ends_on->gte($today));
    }

    /**
     * The day after the last work that has dates, or null when nothing has them.
     *
     * @param  Collection<int, InstallerAssignment>  $open
     */
    private static function freeFrom(Collection $open): ?CarbonImmutable
    {
        $last = $open->filter(fn (InstallerAssignment $one): bool => $one->ends_on !== null && $one->ends_on->gte(self::today()))->max('ends_on');

        return $last === null ? null : CarbonImmutable::parse($last->toDateString())->addDay();
    }

    /** @param  Collection<int, InstallerAssignment>  $open */
    private static function nextFree(Collection $open): string
    {
        return self::freeFrom($open)?->format('M j, Y')
            ?? ($open->contains(fn (InstallerAssignment $one): bool => $one->ends_on === null) ? 'Dates not set yet' : 'Now');
    }

    /**
     * Six weeks: a bar for each open work, and for work finished in them,
     * placed in percent. A phone gets all open work as a list.
     *
     * @param  Collection<int, InstallerAssignment>  $open
     * @param  Collection<int, InstallerAssignment>  $finished
     * @return array<string, mixed>
     */
    private static function schedule(Collection $open, Collection $finished, ?string $week): array
    {
        $today = self::today();
        $thisWeek = $today->startOfWeek(CarbonImmutable::MONDAY);
        $monday = $week === null ? $thisWeek : CarbonImmutable::parse($week)->startOfWeek(CarbonImmutable::MONDAY);
        $last = $monday->addDays(self::DAYS - 1);
        $done = $finished->filter(fn (InstallerAssignment $one): bool => $one->starts_on !== null && $one->ends_on !== null && $one->starts_on->lte($last) && $one->ends_on->gte($monday));
        $percent = fn (float $days): float => round($days / self::DAYS * 100, 3);
        $free = self::freeFrom($open);
        $undated = $open->filter(fn (InstallerAssignment $one): bool => $one->ends_on === null);
        $target = $free === null ? null : $undated->map(fn (InstallerAssignment $one) => $one->inquiry->target_date)->filter()->filter(fn ($day): bool => $day->gt($free))->min();
        $item = fn (InstallerAssignment $one): array => [
            'when' => self::dates($one) ?? self::when($one),
            'title' => "{$one->inquiry->reference}, {$one->inquiry->title()}",
            'badge' => match (true) {
                $one->ends_on === null => ['label' => 'No dates yet', 'tone' => 'amber'],
                $one->starts_on?->lte($today) && $one->ends_on->gte($today) => ['label' => 'Now', 'tone' => 'sky'],
                default => ['label' => 'Dates set', 'tone' => 'slate'],
            },
        ];
        $until = $target?->copy()->subDay();

        return [
            'weeks' => array_map(fn (int $week): string => $monday->addWeeks($week)->format('M j'), range(0, 5)),
            'title' => $monday->format($monday->year === $last->year ? 'M j' : 'M j, Y').' to '.$last->format('M j, Y'),
            'previous' => $monday->subWeek()->toDateString(),
            'this_week' => $thisWeek->toDateString(),
            'next' => $monday->addWeek()->toDateString(),
            'today' => $today->betweenIncluded($monday, $last) ? $percent($monday->diffInDays($today) + 0.5) : null,
            'rows' => $done->concat($open)->map(function (InstallerAssignment $one) use ($monday, $percent, $done): array {
                $from = $one->starts_on ?? $one->inquiry->target_date;
                $isSet = $one->starts_on !== null && $one->ends_on !== null;
                $start = $from === null ? null : $monday->diffInDays($from);
                // One with no dates takes a week around its target date.
                $end = $start === null ? null : ($isSet ? $monday->diffInDays($one->ends_on) + 1 : $start + 7);
                $isShown = $start !== null && $end > 0 && $start < self::DAYS;

                return [
                    'reference' => $one->inquiry->reference,
                    'title' => $one->inquiry->title(),
                    'label' => self::dates($one) ?? ($one->inquiry->target_date === null ? 'No dates yet' : 'Target '.$one->inquiry->target_date->format('M j')),
                    'set' => $isSet,
                    'done' => $done->contains($one),
                    'left' => $isShown ? $percent(max(0, $start)) : null,
                    'width' => $isShown ? $percent(min(self::DAYS, $end) - max(0, $start)) : null,
                ];
            })->values()->all(),
            'list' => [
                ...$open->filter(fn (InstallerAssignment $one): bool => $one->ends_on !== null)->map($item)->values()->all(),
                ...($free === null && $undated->isNotEmpty() ? [] : [[
                    'when' => match (true) {
                        $free === null => 'Now',
                        $until === null => 'From '.$free->format('M j'),
                        default => $free->format('M j').' to '.$until->format($free->isSameMonth($until) ? 'j' : 'M j'),
                    },
                    'title' => 'Nothing booked',
                    'badge' => ['label' => 'Free', 'tone' => 'green'],
                ]]),
                ...$undated->map($item)->values()->all(),
            ],
        ];
    }

    /** @return array{name: string, url: string|null}|null */
    private static function quotation(Inquiry $inquiry): ?array
    {
        $quotation = $inquiry->acceptedQuotation();
        $letter = $quotation?->letters->first();

        return $quotation === null ? null : [
            'name' => "Quotation {$quotation->name()}",
            'url' => $letter === null ? null : PrivateFiles::present($letter)['url'],
        ];
    }

    /** @return array{title: string, text: string, badge: array{label: string, tone: string}} */
    private static function past(InstallerAssignment $one): array
    {
        $inquiry = $one->inquiry;
        $next = self::next($one);

        return [
            'title' => "{$inquiry->reference}, {$inquiry->title()}",
            'text' => $one->removed_at === null
                ? collect([self::dates($one), self::quotation($inquiry)['name'] ?? null])->filter()->join('. ').'.'
                : ($next === null ? 'Ended' : 'Replaced').' on '.LocalTime::shortDay($one->removed_at).($next === null ? '' : " by {$next->installer->name}").". {$one->removal_reason}",
            'badge' => match (true) {
                $one->removed_at !== null && $next !== null => ['label' => 'Replaced', 'tone' => 'slate'],
                $one->removed_at !== null => ['label' => 'Cancelled', 'tone' => 'rose'],
                default => InquiryPresenter::status($inquiry),
            },
        ];
    }

    /** Who took over from a past assignment. */
    private static function next(InstallerAssignment $one): ?InstallerAssignment
    {
        return $one->inquiry->installerAssignments->first(fn (InstallerAssignment $other): bool => $other->id > $one->id)
            ?? $one->inquiry->installerAssignments->first(fn (InstallerAssignment $other): bool => $other->id !== $one->id && $other->removed_at === null);
    }

    /**
     * What happened last: their assignments, and changes to their details.
     *
     * @param  Collection<int, InstallerAssignment>  $assignments
     * @param  Collection<int, AuditLog>  $logs
     * @return list<array{title: string, text: string}>
     */
    private static function changes(Collection $assignments, Collection $logs): array
    {
        $changes = collect();

        foreach ($assignments as $one) {
            $changes->push(["Assigned to {$one->inquiry->reference}", $one->created_at, $one->assigned_by]);

            if ($one->removed_at !== null) {
                $changes->push(["Taken off {$one->inquiry->reference}", $one->removed_at, null]);
            }
        }

        $people = $assignments->pluck('assignedBy.name', 'assigned_by');

        return array_values($changes
            ->map(fn (array $change): array => [$change[0], $change[1], $change[2] === null ? null : $people->get($change[2])])
            ->concat($logs->map(fn (AuditLog $log): array => [self::change($log), $log->created_at, $log->user?->name]))
            ->sortByDesc(fn (array $change): int => $change[1]->getTimestamp())
            ->take(self::CHANGES)
            ->map(fn (array $change): array => [
                'title' => $change[0],
                'text' => collect([$change[2], LocalTime::shortDay($change[1]), LocalTime::clock($change[1])])->filter()->join(', '),
            ])->all());
    }

    private static function change(AuditLog $log): string
    {
        $new = $log->values->pluck('new_value', 'field');

        return match (true) {
            $log->event === 'installer.added' => 'Added',
            $new->has('is_active') => $new['is_active'] === '1' ? 'Reactivated' : 'Deactivated',
            $new->has('phone') && $new->has('name') => 'Name and phone changed',
            $new->has('phone') => 'Phone changed',
            default => 'Name changed',
        };
    }

    private static function inquiries(int $count): string
    {
        return $count === 1 ? '1 inquiry' : "{$count} inquiries";
    }
}
