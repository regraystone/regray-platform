<?php

namespace App\Http\Controllers\Owner;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Preorder;
use App\Queries\AccountingWork;
use App\Queries\Reports;
use App\Queries\SupplyWork;
use App\Services\MaterialReleaseService;
use App\Services\WorkNotifier;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Leads, quotations, approval time, money and finished projects over some months, and what clients still owe, the stock, the preorders and the delays today. */
class ReportController extends Controller
{
    public function __invoke(Request $request, AccountingWork $work, SupplyWork $supply, WorkNotifier $notifier, MaterialReleaseService $release): Response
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
        $preorders = Reports::preorders($supply);
        $late = $preorders->filter->isLate()->sortBy('expected_at');
        $projects = $reports->projects();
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
            'stock' => Reports::stock(),
            'preorders' => [
                'waiting' => $preorders->count(),
                'late' => $late->count(),
                'next' => $preorders->reject->isLate()->first()?->expected_at?->format('M j, Y'),
                'rows' => $late->map(fn (Preorder $preorder): array => [
                    'id' => $preorder->id,
                    'name' => $release->preorderName($preorder),
                    'reference' => $preorder->inquiryItem->project->inquiry->reference,
                    'client' => $preorder->inquiryItem->project->inquiry->client->full_name,
                    'expected' => $preorder->expected_at?->format('M j, Y'),
                    'late' => $this->many((int) $preorder->expected_at?->startOfDay()->diffInDays(today()), 'day'),
                    'url' => $notifier->inquiryUrl($request->user(), $preorder->inquiryItem->project->inquiry),
                ])->values(),
            ],
            'projects' => [
                ...$projects,
                'percent' => $projects['finished'] === 0 ? null : (int) round($projects['on_time'] / $projects['finished'] * 100),
                'rows' => Reports::delayed()->map(fn (array $row): array => [
                    'reference' => $row['inquiry']->reference,
                    'client' => $row['inquiry']->client->full_name,
                    'title' => $row['inquiry']->title(),
                    'since' => LocalTime::shortDay($row['since']),
                    'days' => $this->many((int) LocalTime::from($row['since'])->startOfDay()->diffInDays(LocalTime::now()->startOfDay()), 'day'),
                    'reason' => $row['reason'],
                    'url' => $notifier->inquiryUrl($request->user(), $row['inquiry']),
                ])->values(),
            ],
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
