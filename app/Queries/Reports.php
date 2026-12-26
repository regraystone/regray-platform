<?php

namespace App\Queries;

use App\Enums\InquiryDecisionType;
use App\Enums\InquiryStatus;
use App\Enums\LeadSource;
use App\Enums\PaymentMethod;
use App\Enums\QuotationDecision;
use App\Enums\QuotationResponseDecision;
use App\Models\Inquiry;
use App\Models\InquiryDecision;
use App\Models\InquiryProject;
use App\Models\InquiryStatusHistory;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Preorder;
use App\Models\ProductVariant;
use App\Models\Quotation;
use App\Models\RefundPayment;
use App\Models\StockItem;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\StockLevels;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The figures of the reports, between two moments. */
final readonly class Reports
{
    /** How many reasons for losing a lead are named. The rest are counted together. */
    private const int REASONS = 8;

    public function __construct(private CarbonImmutable $from, private CarbonImmutable $to) {}

    /**
     * What was quoted and what clients approved of it, in centavos. An inquiry
     * counts once, by the revision the client approved or else the last one
     * they got, on the day the owner approved it.
     *
     * @return array{quoted: int, count: int, approved: int}
     */
    public function quotations(): array
    {
        $figures = ['quoted' => 0, 'count' => 0, 'approved' => 0];

        $inquiries = Quotation::query()
            ->whereIn('inquiry_id', Quotation::query()
                ->join('quotation_approvals', 'quotation_approvals.quotation_id', '=', 'quotations.id')
                ->where('quotation_approvals.decision', QuotationDecision::Approved)
                ->whereBetween('quotation_approvals.decided_at', $this->between())
                ->select('quotations.inquiry_id'))
            ->with(['approval', 'response'])
            ->orderByDesc('revision')
            ->get()
            ->filter(fn (Quotation $quotation): bool => $quotation->isApprovedByOwner())
            ->groupBy('inquiry_id');

        foreach ($inquiries as $revisions) {
            $accepted = $revisions->first(fn (Quotation $quotation): bool => $quotation->response?->decision === QuotationResponseDecision::Approved);
            $counted = $accepted ?? $revisions->firstOrFail();

            if ($counted->approval?->decided_at->between($this->from, $this->to)) {
                $figures['count']++;
                $figures['quoted'] += Money::centavos($counted->total);
                $figures['approved'] += $accepted === null ? 0 : Money::centavos($accepted->total);
            }
        }

        return $figures;
    }

    /**
     * How long a quotation waits for the owner on average, in seconds. Each
     * decision is timed from when that version was submitted, which the audit
     * log keeps. Null when nothing was decided.
     */
    public function approvalTime(): ?int
    {
        $seconds = DB::table('quotation_approvals as decided')
            ->whereBetween('decided.decided_at', $this->between())
            ->selectRaw(
                'avg(extract(epoch from decided.decided_at - (select max(sent.created_at) from audit_logs as sent where sent.event = ? and sent.subject_type = ? and sent.subject_id = decided.quotation_id and sent.created_at <= decided.decided_at))) as seconds',
                ['quotation.submitted', (new Quotation)->getMorphClass()],
            )
            ->value('seconds');

        return $seconds === null ? null : (int) round((float) $seconds);
    }

    /**
     * What came in from clients and what went back to them, in centavos. What
     * came in is split by how it was paid.
     *
     * @return array{total: int, count: int, refunded: int, methods: list<array{label: string, amount: int}>}
     */
    public function collections(): array
    {
        $payments = Payment::query()->counted()
            ->whereRaw(Payment::COUNTED.' between ? and ?', $this->between())
            ->get(['id', 'method', 'amount']);

        return [
            'total' => self::sum($payments),
            'count' => $payments->count(),
            'refunded' => Money::centavos((string) RefundPayment::query()->whereBetween('paid_at', $this->between())->sum('amount')),
            'methods' => array_values(Collection::make(PaymentMethod::cases())
                ->map(fn (PaymentMethod $method): array => ['label' => $method->label(), 'amount' => self::sum($payments->where('method', $method))])
                ->where('amount', '>', 0)
                ->sortByDesc('amount')
                ->all()),
        ];
    }

    /**
     * What clients still have to pay today, in centavos, whatever the dates of
     * the report.
     *
     * @return array{total: int, count: int}
     */
    public static function outstanding(): array
    {
        $owed = Inquiry::query()->accepted()
            ->whereNotIn('status', [InquiryStatus::ForRefund, InquiryStatus::Cancelled])
            ->whereRaw(AccountingWork::TOTAL.' > '.AccountingWork::NET)
            ->selectRaw(AccountingWork::TOTAL.' - '.AccountingWork::NET.' as owed')
            ->toBase()
            ->pluck('owed');

        return ['total' => (int) $owed->sum(fn (mixed $amount): int => Money::centavos((string) $amount)), 'count' => $owed->count()];
    }

    /**
     * The stock on hand today, whatever the dates of the report: slabs for
     * sale and held for paid orders, other stone by its unit, and supplies.
     *
     * @return array{slabs: int, stones: int, held: int, other: list<string>, supplies: int, low: list<array{name: string, left: string, level: int}>}
     */
    public static function stock(): array
    {
        $rows = StockLevels::items()->with('product')->get();
        $slabs = $rows->filter(fn (StockItem $item): bool => $item->isSlab());
        $available = $slabs->filter(fn (StockItem $item): bool => (float) $item->getAttribute('available') > 0);

        return [
            'slabs' => $available->count(),
            'stones' => $available->pluck('product_id')->unique()->count(),
            'held' => $slabs->filter(fn (StockItem $item): bool => (float) $item->getAttribute('reserved') > 0)->count(),
            'other' => array_values($rows->filter(fn (StockItem $item): bool => $item->unit !== null)
                ->groupBy(fn (StockItem $item): string => $item->unit->value ?? '')
                ->map(fn (Collection $items, string $unit): string => StockItem::number((float) $items->sum(fn (StockItem $item): float => (float) $item->getAttribute('available')))." {$unit}")
                ->all()),
            'supplies' => $rows->filter(fn (StockItem $item): bool => $item->isSupply())->pluck('product_id')->unique()->count(),
            'low' => array_values(StockLevels::low()->map(fn (ProductVariant $variant): array => [
                'name' => $variant->product->name.(($size = implode(', ', array_filter([$variant->size?->label(), $variant->thickness?->label()]))) === '' ? '' : ", {$size}"),
                'left' => StockItem::number((float) $variant->getAttribute('left')),
                'level' => (int) $variant->low_stock_level,
            ])->all()),
        ];
    }

    /**
     * Stone and finished furniture clients are waiting for, with the late
     * ones first, the latest of them at the top.
     *
     * @return EloquentCollection<int, Preorder>
     */
    public static function preorders(SupplyWork $work): EloquentCollection
    {
        return $work->waitingPreorders()
            ->with(['inquiryItem.product.brand', 'inquiryItem.project.inquiry.client'])
            ->orderByRaw('expected_at is null')
            ->orderBy('expected_at')
            ->get();
    }

    /** @param  Collection<int, Payment>  $payments */
    private static function sum(Collection $payments): int
    {
        return (int) $payments->sum(fn (Payment $payment): int => Money::centavos($payment->amount));
    }

    /**
     * The leads that came in: where from, what happened to them, and why they
     * were lost. A lead goes by the latest decision on its inquiries.
     *
     * @return array{total: int, sources: list<array{label: string, count: int}>, outcomes: list<array{label: string, count: int}>, reasons: list<array{label: string, count: int}>}
     */
    public function leads(): array
    {
        $latest = fn (string $column): Builder => InquiryDecision::query()
            ->join('inquiries', 'inquiries.id', '=', 'inquiry_decisions.inquiry_id')
            ->whereColumn('inquiries.client_id', 'leads.client_id')
            ->latest('inquiry_decisions.decided_at')
            ->latest('inquiry_decisions.id')
            ->limit(1)
            ->select("inquiry_decisions.{$column}");

        $leads = Lead::query()
            ->whereBetween('created_at', $this->between())
            ->select('source')
            ->selectSub($latest('decision'), 'outcome')
            ->selectSub($latest('reason'), 'lost_reason')
            ->toBase()
            ->get();
        $lost = $leads->where('outcome', InquiryDecisionType::Lost->value);

        return [
            'total' => $leads->count(),
            'sources' => $this->ranked(Collection::make(LeadSource::cases())->map(fn (LeadSource $source): array => [
                'label' => $source->label(),
                'count' => $leads->where('source', $source->value)->count(),
            ])),
            'outcomes' => [
                ['label' => 'Qualified', 'count' => $leads->where('outcome', InquiryDecisionType::Qualified->value)->count()],
                ['label' => 'Lost', 'count' => $lost->count()],
                ['label' => 'Still open', 'count' => $leads->whereNull('outcome')->count()],
            ],
            'reasons' => $this->reasons($lost->pluck('lost_reason')->map(fn (mixed $reason): string => trim((string) $reason))),
        ];
    }

    /**
     * Marketing writes the reasons, so the same one in other letters counts as one.
     *
     * @param  Collection<int, string>  $written
     * @return list<array{label: string, count: int}>
     */
    private function reasons(Collection $written): array
    {
        $reasons = $this->ranked($written
            ->groupBy(fn (string $reason): string => mb_strtolower(rtrim($reason, '. ')))
            ->map(fn (Collection $same): array => ['label' => rtrim((string) $same->first(), '. ') ?: 'No reason given', 'count' => $same->count()]));

        if (count($reasons) <= self::REASONS) {
            return $reasons;
        }

        return [
            ...array_slice($reasons, 0, self::REASONS - 1),
            ['label' => 'Other reasons', 'count' => array_sum(array_column(array_slice($reasons, self::REASONS - 1), 'count'))],
        ];
    }

    /**
     * The most first.
     *
     * @param  Collection<array-key, array{label: string, count: int}>  $rows
     * @return list<array{label: string, count: int}>
     */
    private function ranked(Collection $rows): array
    {
        return array_values($rows->sortByDesc('count')->all());
    }

    /**
     * The projects finished between the dates, on time or after the target
     * completion of the schedule the client approved, and the inquiries
     * completed or marked Delayed then. A project with no approved schedule
     * counts as on time, because it had no date to miss.
     *
     * @return array{finished: int, on_time: int, late: int, completed: int, delayed: int}
     */
    public function projects(): array
    {
        $finished = InquiryProject::query()
            ->whereBetween('finished_at', $this->between())
            ->with(['inquiry.schedules.response', 'inquiry.schedules.projects'])
            ->get();
        $late = $finished->filter(function (InquiryProject $project): bool {
            $target = $project->inquiry->approvedSchedule()?->projects->firstWhere('inquiry_project_id', $project->id)?->ends_on;

            return $target !== null && $project->finished_at !== null && LocalTime::from($project->finished_at)->format('Y-m-d') > $target->format('Y-m-d');
        })->count();
        $reached = fn (InquiryStatus $status): int => InquiryStatusHistory::query()
            ->where('status', $status)
            ->whereBetween('changed_at', $this->between())
            ->distinct()
            ->count('inquiry_id');

        return [
            'finished' => $finished->count(),
            'on_time' => $finished->count() - $late,
            'late' => $late,
            'completed' => $reached(InquiryStatus::Completed),
            'delayed' => $reached(InquiryStatus::Delayed),
        ];
    }

    /**
     * The inquiries Delayed today, whatever the dates of the report, the
     * longest delayed first.
     *
     * @return Collection<int, array{inquiry: Inquiry, since: CarbonImmutable, reason: string}>
     */
    public static function delayed(): Collection
    {
        return Inquiry::query()
            ->where('status', InquiryStatus::Delayed)
            ->with(['client', 'projects', 'statusHistory', 'staff.user'])
            ->get()
            ->map(function (Inquiry $inquiry): array {
                $row = $inquiry->statusHistory->last(fn (InquiryStatusHistory $row): bool => $row->status === InquiryStatus::Delayed);

                return [
                    'inquiry' => $inquiry,
                    'since' => CarbonImmutable::instance($row !== null ? $row->changed_at : ($inquiry->updated_at ?? now())),
                    'reason' => trim((string) $row?->reason),
                ];
            })
            ->sortBy('since')
            ->values();
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function between(): array
    {
        return [$this->from->utc(), $this->to->utc()];
    }
}
