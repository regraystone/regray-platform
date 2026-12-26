<?php

namespace App\Http\Presenters;

use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Holiday;
use App\Models\Installer;
use App\Models\User;
use App\Queries\VisitCalendar;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** A day, a week or a month of the calendar, picked by `view` and `day` in the address. */
class CalendarPresenter
{
    /** How much the calendar shows at once. */
    public const array VIEWS = ['day', 'week', 'month'];

    public function __construct(private readonly VisitCalendar $visits) {}

    /** @return array<string, mixed> */
    public function present(Request $request): array
    {
        $day = $this->day($request->query('day'));
        $view = in_array($request->query('view'), self::VIEWS, true) ? (string) $request->query('view') : 'week';
        // A month shows whole weeks, so it starts on a Monday and ends on a Sunday.
        [$from, $to] = match ($view) {
            'day' => [$day, $day->endOfDay()],
            'month' => [$day->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY), $day->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)],
            default => [$day->startOfWeek(CarbonImmutable::MONDAY), $day->endOfWeek(CarbonImmutable::SUNDAY)],
        };
        $options = $this->options($request->user());
        $filters = $this->filters($request, $options);
        $holidays = Holiday::query()->whereBetween('holiday_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])->pluck('name', 'holiday_date')
            ->mapWithKeys(fn (string $name, string $date): array => [substr($date, 0, 10) => $name]);
        $days = [];

        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $days[] = [
                'date' => $date->format('Y-m-d'),
                'weekday' => $date->format('D'),
                'number' => $date->day,
                'is_today' => $date->isSameDay(LocalTime::now()),
                'in_month' => $view !== 'month' || $date->month === $day->month,
                'holiday' => $holidays[$date->format('Y-m-d')] ?? null,
            ];
        }

        return [
            'today' => LocalTime::now()->format('Y-m-d'),
            'day' => $day->format('Y-m-d'),
            'view' => $view,
            'title' => match ($view) {
                'day' => $day->format('l, F j, Y'),
                'month' => $day->format('F Y'),
                default => $from->format('F j').' to '.$to->format($from->month === $to->month ? 'j' : 'F j'),
            },
            'previous' => (match ($view) {
                'day' => $day->subDay(),
                'month' => $day->startOfMonth()->subMonth(),
                default => $day->subWeek(),
            })->format('Y-m-d'),
            'next' => (match ($view) {
                'day' => $day->addDay(),
                'month' => $day->startOfMonth()->addMonth(),
                default => $day->addWeek(),
            })->format('Y-m-d'),
            'days' => $days,
            'filters' => $options,
            'chosen' => [
                'installer' => isset($filters['installer']) ? (string) $filters['installer'] : '',
                'coordinator' => isset($filters['coordinator']) ? (string) $filters['coordinator'] : '',
                'status' => $filters['status'] ?? '',
            ],
            'visits' => $this->visits->between($request->user(), $from, $to, [
                'day' => $day->format('Y-m-d'),
                ...($view === 'week' ? [] : ['view' => $view]),
                ...array_map('strval', $filters),
            ], $filters),
        ];
    }

    /**
     * What the user can filter by. Installers and coordinators only for those
     * who see the work of every inquiry at its step.
     *
     * @return array{installers: list<array{value: string, label: string}>, coordinators: list<array{value: string, label: string}>, statuses: list<array{value: string, label: string}>}
     */
    private function options(User $user): array
    {
        $work = $user->can(Permission::SchedulesManage->value) || $user->can(Permission::InstallersAssign->value) || $user->can(Permission::InquiriesViewAll->value);

        return [
            'installers' => $work ? array_values(Installer::query()->active()->orderBy('name')->get()
                ->map(fn (Installer $installer): array => ['value' => (string) $installer->id, 'label' => $installer->name])->all()) : [],
            'coordinators' => $work ? array_values(User::role(Role::ProjectCoordinator->value)->active()->orderBy('name')->get()
                ->map(fn (User $coordinator): array => ['value' => (string) $coordinator->id, 'label' => $coordinator->name])->all()) : [],
            'statuses' => array_map(fn (InquiryStatus $status): array => ['value' => $status->value, 'label' => $status->label()], InquiryStatus::open()),
        ];
    }

    /**
     * The filters in the address, keeping only the choices offered.
     *
     * @param  array{installers: list<array{value: string, label: string}>, coordinators: list<array{value: string, label: string}>, statuses: list<array{value: string, label: string}>}  $options
     * @return array{installer?: int, coordinator?: int, status?: string}
     */
    private function filters(Request $request, array $options): array
    {
        $offered = fn (string $key, string $list): ?string => in_array($request->query($key), array_column($options[$list], 'value'), true) ? (string) $request->query($key) : null;
        $installer = $offered('installer', 'installers');
        $coordinator = $offered('coordinator', 'coordinators');
        $status = $offered('status', 'statuses');

        return array_filter([
            'installer' => $installer === null ? null : (int) $installer,
            'coordinator' => $coordinator === null ? null : (int) $coordinator,
            'status' => $status,
        ], fn (mixed $value): bool => $value !== null);
    }

    private function day(mixed $text): CarbonImmutable
    {
        return is_string($text) && preg_match('/^20\d\d-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $text) === 1
            ? LocalTime::parse($text)
            : LocalTime::now()->startOfDay();
    }
}
