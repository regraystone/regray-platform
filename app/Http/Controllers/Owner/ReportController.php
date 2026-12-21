<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Queries\Reports;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Leads, quotations and approval time over some months. */
class ReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $to = isset($data['to']) ? LocalTime::parse($data['to']) : LocalTime::now()->startOfDay();
        // This month and the five before it, until other dates are chosen.
        $from = isset($data['from']) ? LocalTime::parse($data['from']) : $to->startOfMonth()->subMonths(5);

        $reports = new Reports($from, $to->endOfDay());
        $quotations = $reports->quotations();
        $time = $reports->approvalTime();

        return Inertia::render('owner/reports', [
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'today' => LocalTime::now()->format('Y-m-d'),
            'range' => $from->format($from->year === $to->year ? 'M j' : 'M j, Y').' to '.$to->format('M j, Y'),
            'quoted' => ['short' => Money::short($quotations['quoted']), 'full' => Money::signed($quotations['quoted']), 'count' => $quotations['count']],
            'approved' => [
                'short' => Money::short($quotations['approved']),
                'full' => Money::signed($quotations['approved']),
                'percent' => $quotations['quoted'] === 0 ? null : (int) round($quotations['approved'] / $quotations['quoted'] * 100),
            ],
            'approval_time' => match (true) {
                $time === null => null,
                $time < 3_600 => $this->many((int) max(1, round($time / 60)), 'minute'),
                $time < 172_800 => $this->many((int) round($time / 3_600), 'hour'),
                default => $this->many((int) round($time / 86_400), 'day'),
            },
            'leads' => $reports->leads(),
        ]);
    }

    private function many(int $count, string $unit): string
    {
        return "{$count} {$unit}".($count === 1 ? '' : 's');
    }
}
