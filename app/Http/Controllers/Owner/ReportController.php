<?php

namespace App\Http\Controllers\Owner;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Queries\AccountingWork;
use App\Queries\Reports;
use App\Services\WorkNotifier;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Leads, quotations, approval time and money over some months, and what clients still owe today. */
class ReportController extends Controller
{
    public function __invoke(Request $request, AccountingWork $work, WorkNotifier $notifier): Response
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
        $collected = $reports->collections();
        $outstanding = Reports::outstanding();
        $overdue = $work->open()
            ->filter(fn (array $row): bool => $row['ledger']->isLate())
            ->sortByDesc(fn (array $row): int => $row['ledger']->request?->daysLate() ?? 0);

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
            'collected' => [
                'short' => Money::short($collected['total']),
                'full' => Money::signed($collected['total']),
                'count' => $collected['count'],
                'refunded' => $collected['refunded'] === 0 ? null : Money::signed($collected['refunded']),
                'methods' => array_map(fn (array $row): array => [
                    'label' => $row['label'],
                    'amount' => Money::signed($row['amount']),
                    'percent' => (int) round($row['amount'] / max(1, $collected['total']) * 100),
                ], $collected['methods']),
            ],
            'outstanding' => ['short' => Money::short($outstanding['total']), 'full' => Money::signed($outstanding['total']), 'count' => $outstanding['count']],
            'overdue' => [
                'total' => Money::signed((int) $overdue->sum(fn (array $row): int => $row['ledger']->due()['amount'] ?? 0)),
                'rows' => $overdue->map(fn (array $row): array => [
                    'reference' => $row['inquiry']->reference,
                    'client' => $row['inquiry']->client->full_name,
                    'sales' => $row['inquiry']->assigned(Role::Sales)?->name,
                    'late' => $this->many($row['ledger']->request?->daysLate() ?? 0, 'day'),
                    'amount' => Money::signed($row['ledger']->due()['amount'] ?? 0),
                    'url' => $notifier->inquiryUrl($request->user(), $row['inquiry']),
                ])->values(),
            ],
        ]);
    }

    private function many(int $count, string $unit): string
    {
        return "{$count} {$unit}".($count === 1 ? '' : 's');
    }
}
