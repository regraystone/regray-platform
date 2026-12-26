<?php

namespace App\Support;

use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Counts project durations in working days: Monday to Saturday, without the
 * Administrator's holidays. A Sunday or holiday added to a project counts too.
 */
final class WorkingDays
{
    /** The longest a project can run, so a count always ends. */
    public const int MAX = 365;

    /** @param  array<string, true>  $holidays  Dates as "Y-m-d". */
    private function __construct(private readonly array $holidays) {}

    /** The holidays between two dates, read once. */
    public static function between(CarbonInterface $from, CarbonInterface $to): self
    {
        $dates = Holiday::query()
            ->whereBetween('holiday_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->pluck('holiday_date')
            ->map(fn (mixed $day): string => CarbonImmutable::parse($day)->format('Y-m-d'));

        return new self(array_fill_keys($dates->all(), true));
    }

    /** From a date to as far as a project can run. */
    public static function from(CarbonInterface $start): self
    {
        return self::between($start, CarbonImmutable::parse($start->format('Y-m-d'))->addDays(self::MAX * 2));
    }

    public function isHoliday(CarbonInterface $day): bool
    {
        return isset($this->holidays[$day->format('Y-m-d')]);
    }

    /**
     * Monday to Saturday and not a holiday, or a day added to the project.
     *
     * @param  list<string>  $extra  Sundays and holidays worked, as "Y-m-d".
     */
    public function isWorking(CarbonInterface $day, array $extra = []): bool
    {
        return in_array($day->format('Y-m-d'), $extra, true) || (! $day->isSunday() && ! $this->isHoliday($day));
    }

    /**
     * The day a project ends that starts on $start and runs $days working days.
     *
     * @param  list<string>  $extra  Sundays and holidays worked, as "Y-m-d".
     */
    public function end(CarbonInterface $start, int $days, array $extra = []): CarbonImmutable
    {
        $day = CarbonImmutable::parse($start->format('Y-m-d'));
        $left = max(1, min($days, self::MAX));

        for ($i = 0; $i < self::MAX * 2; $i++, $day = $day->addDay()) {
            if ($this->isWorking($day, $extra) && --$left === 0) {
                return $day;
            }
        }

        return $day;
    }

    /**
     * How many working days there are from $start to $end, both counted.
     *
     * @param  list<string>  $extra
     */
    public function count(CarbonInterface $start, CarbonInterface $end, array $extra = []): int
    {
        $count = 0;
        // By the date alone, as the two may be in different time zones.
        $last = $end->format('Y-m-d');

        for ($day = CarbonImmutable::parse($start->format('Y-m-d')); $day->format('Y-m-d') <= $last; $day = $day->addDay()) {
            $count += $this->isWorking($day, $extra) ? 1 : 0;
        }

        return $count;
    }
}
