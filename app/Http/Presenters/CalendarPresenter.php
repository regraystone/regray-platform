<?php

namespace App\Http\Presenters;

use App\Models\Holiday;
use App\Queries\VisitCalendar;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** One week of the calendar, picked by `day` in the address. */
class CalendarPresenter
{
    public function __construct(private readonly VisitCalendar $visits) {}

    /** @return array<string, mixed> */
    public function present(Request $request): array
    {
        $day = $this->day($request->query('day'));
        $from = $day->startOfWeek(CarbonImmutable::MONDAY);
        $to = $day->endOfWeek(CarbonImmutable::SUNDAY);
        $holidays = Holiday::query()->whereBetween('holiday_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])->pluck('name', 'holiday_date')
            ->mapWithKeys(fn (string $name, string $date): array => [substr($date, 0, 10) => $name]);
        $days = [];

        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $days[] = [
                'date' => $date->format('Y-m-d'),
                'weekday' => $date->format('D'),
                'number' => $date->day,
                'is_today' => $date->isSameDay(LocalTime::now()),
                'holiday' => $holidays[$date->format('Y-m-d')] ?? null,
            ];
        }

        return [
            'today' => LocalTime::now()->format('Y-m-d'),
            'day' => $day->format('Y-m-d'),
            'title' => $from->format('F j').' to '.$to->format($from->month === $to->month ? 'j' : 'F j'),
            'previous' => $day->subWeek()->format('Y-m-d'),
            'next' => $day->addWeek()->format('Y-m-d'),
            'days' => $days,
            'visits' => $this->visits->between($request->user(), $from, $to, $day->format('Y-m-d')),
        ];
    }

    private function day(mixed $text): CarbonImmutable
    {
        return is_string($text) && preg_match('/^20\d\d-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $text) === 1
            ? LocalTime::parse($text)
            : LocalTime::now()->startOfDay();
    }
}
