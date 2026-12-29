<?php

namespace App\Http\Presenters;

use App\Models\Holiday;
use App\Queries\VisitCalendar;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** A month of the calendar, the one that `day` in the address is in. */
class CalendarPresenter
{
    public function __construct(private readonly VisitCalendar $visits) {}

    /** @return array<string, mixed> */
    public function present(Request $request): array
    {
        $user = $request->user();
        $isClient = ! $user->isStaff();
        $day = $this->day($request->query('day'));
        // It shows whole weeks, so it starts on a Monday and ends on a Sunday.
        [$from, $to] = [$day->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY), $day->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)];
        $holidays = Holiday::query()->whereBetween('holiday_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])->pluck('name', 'holiday_date')
            ->mapWithKeys(fn (string $name, string $date): array => [substr($date, 0, 10) => $name]);
        $days = [];

        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $days[] = [
                'date' => $date->format('Y-m-d'),
                'weekday' => $date->format('D'),
                'number' => $date->day,
                'is_today' => $date->isSameDay(LocalTime::now()),
                'in_month' => $date->month === $day->month,
                'holiday' => $holidays[$date->format('Y-m-d')] ?? null,
            ];
        }

        $shown = $this->visits->between($user, $from, $to, ['day' => $day->format('Y-m-d')]);
        $today = LocalTime::now()->startOfDay();
        $coming = $isClient ? $this->visits->between($user, $today, $today->addYear(), ['day' => $day->format('Y-m-d')]) : ['visits' => [], 'windows' => []];

        return [
            'today' => LocalTime::now()->format('Y-m-d'),
            'day' => $day->format('Y-m-d'),
            'title' => $day->format('F Y'),
            'previous' => $day->startOfMonth()->subMonth()->format('Y-m-d'),
            'next' => $day->startOfMonth()->addMonth()->format('Y-m-d'),
            'days' => $days,
            'visits' => $shown['visits'],
            'coming' => $coming['visits'],
            // An object in the page, also when it is empty.
            'windows' => (object) [...$coming['windows'], ...$shown['windows']],
            'kinds' => VisitCalendar::kinds($user),
            'is_client' => $isClient,
        ];
    }

    private function day(mixed $text): CarbonImmutable
    {
        return is_string($text) && preg_match('/^20\d\d-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $text) === 1
            ? LocalTime::parse($text)
            : LocalTime::now()->startOfDay();
    }
}
