<?php

namespace App\Http\Presenters;

use App\Models\Holiday;
use App\Queries\VisitCalendar;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** One view of the calendar, picked by `view` and `day` in the address. */
class CalendarPresenter
{
    public function __construct(private readonly VisitCalendar $visits) {}

    /** @return array<string, mixed> */
    public function present(Request $request): array
    {
        $view = in_array($request->query('view'), ['day', 'weeks', 'month'], true) ? (string) $request->query('view') : 'week';
        $day = $this->day($request->query('day'));

        [$from, $to] = match ($view) {
            'day' => [$day->startOfDay(), $day->endOfDay()],
            'month' => [$day->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY), $day->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)],
            'weeks' => [$day->startOfWeek(CarbonImmutable::MONDAY), $day->addWeek()->endOfWeek(CarbonImmutable::SUNDAY)],
            default => [$day->startOfWeek(CarbonImmutable::MONDAY), $day->endOfWeek(CarbonImmutable::SUNDAY)],
        };

        $step = ['day' => '1 day', 'weeks' => '2 weeks'][$view] ?? '1 week';
        $holidays = Holiday::query()->whereBetween('holiday_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])->pluck('name', 'holiday_date')
            ->mapWithKeys(fn (string $name, string $date): array => [substr($date, 0, 10) => $name]);
        $days = [];

        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $days[] = [
                'date' => $date->format('Y-m-d'),
                'weekday' => $date->format('D'),
                'number' => $date->day,
                'label' => $date->format('l, F j'),
                'in_month' => $date->month === $day->month,
                'is_today' => $date->isSameDay(LocalTime::now()),
                'is_sunday' => $date->isSunday(),
                'holiday' => $holidays[$date->format('Y-m-d')] ?? null,
            ];
        }

        return [
            'view' => $view,
            'day' => $day->format('Y-m-d'),
            'today' => LocalTime::now()->format('Y-m-d'),
            'title' => match ($view) {
                'day' => $day->format('l, F j, Y'),
                'month' => $day->format('F Y'),
                default => $from->format('F j').' to '.$to->format($from->month === $to->month ? 'j' : 'F j'),
            },
            'previous' => ($view === 'month' ? $day->startOfMonth()->subMonth() : $day->sub($step))->format('Y-m-d'),
            'next' => ($view === 'month' ? $day->startOfMonth()->addMonth() : $day->add($step))->format('Y-m-d'),
            'days' => $days,
            'visits' => $this->visits->between($request->user(), $from, $to, ['view' => $view, 'day' => $day->format('Y-m-d')]),
        ];
    }

    private function day(mixed $text): CarbonImmutable
    {
        return is_string($text) && preg_match('/^20\d\d-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $text) === 1
            ? LocalTime::parse($text)
            : LocalTime::now()->startOfDay();
    }
}
