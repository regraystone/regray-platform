<?php

namespace App\Http\Presenters;

use App\Models\Holiday;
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
            'visits' => $this->visits->between($request->user(), $from, $to, [
                'day' => $day->format('Y-m-d'),
                ...($view === 'week' ? [] : ['view' => $view]),
            ]),
        ];
    }

    private function day(mixed $text): CarbonImmutable
    {
        return is_string($text) && preg_match('/^20\d\d-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $text) === 1
            ? LocalTime::parse($text)
            : LocalTime::now()->startOfDay();
    }
}
