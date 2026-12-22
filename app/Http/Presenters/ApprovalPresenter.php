<?php

namespace App\Http\Presenters;

use App\Enums\InitialPaymentType;
use App\Enums\InquiryStatus;
use App\Enums\QuotationFeeType;
use App\Enums\QuotationSource;
use App\Models\File;
use App\Models\InquiryProject;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\QuotationFee;
use App\Models\QuotationItem;
use App\Models\Refund;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\PaymentLedger;
use App\Support\QuotationTotals;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** A quotation as the owner reads it before deciding. */
class ApprovalPresenter
{
    /**
     * One in the list. Needs inquiry.client and createdBy.
     *
     * @return array<string, mixed>
     */
    public static function card(Quotation $quotation): array
    {
        return [
            'id' => $quotation->id,
            'url' => route('owner.approvals.show', $quotation, absolute: false),
            'kind' => $quotation->revision > 1 ? 'Revision' : 'Quotation',
            'waiting' => $quotation->submitted_at?->diffForHumans(now(), CarbonInterface::DIFF_ABSOLUTE),
            'reference' => $quotation->inquiry->reference,
            'name' => $quotation->name(),
            'heading' => "{$quotation->inquiry->reference}, quotation {$quotation->name()}",
            'client' => $quotation->inquiry->client->full_name,
            'by' => $quotation->createdBy?->name,
            'total' => Money::pesos($quotation->total),
        ];
    }

    /**
     * A refund in the same list. Needs quotation.inquiry.client and requestedBy.
     *
     * @return array<string, mixed>
     */
    public static function refundCard(Refund $refund): array
    {
        $inquiry = $refund->quotation->inquiry;

        return [
            'id' => $refund->id,
            'url' => route('owner.refunds.show', $refund, absolute: false),
            'kind' => 'Refund',
            'waiting' => $refund->created_at->diffForHumans(now(), CarbonInterface::DIFF_ABSOLUTE),
            'reference' => $inquiry->reference,
            'name' => null,
            'heading' => "{$inquiry->reference}, refund",
            'client' => $inquiry->client->full_name,
            'by' => $refund->requestedBy?->name,
            'total' => Money::pesos($refund->amount),
        ];
    }

    /**
     * A refund as the owner reads it before deciding. Needs
     * PaymentLedger::LOAD, projects and statusHistory on the inquiry.
     *
     * @return array<string, mixed>
     */
    public static function refund(Refund $refund): array
    {
        $inquiry = $refund->quotation->inquiry;
        $ledger = PaymentLedger::of($inquiry);
        $amount = Money::centavos($refund->amount);

        return [
            ...self::refundCard($refund),
            'title' => $inquiry->title(),
            'status' => InquiryPresenter::status($inquiry),
            'requested' => LocalTime::since($refund->created_at).' at '.LocalTime::clock($refund->created_at),
            'reason' => $refund->reason,
            'is_zero' => $amount === 0,
            'quotation' => $refund->quotation->name(),
            'quotation_total' => Money::pesos($refund->quotation->total),
            'paid' => Money::signed($ledger->net()),
            'kept' => Money::signed($ledger->net() - $amount),
            'payments' => array_values($ledger->payments->map(fn (Payment $payment): array => [
                'how' => $payment->howPaid(),
                'when' => $payment->received_at === null ? '' : LocalTime::shortDay($payment->received_at),
                'amount' => Money::pesos($payment->amount),
            ])->all()),
            'back_to' => $inquiry->status === InquiryStatus::ForRefund ? $inquiry->statusBefore(InquiryStatus::ForRefund)->label() : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(Quotation $quotation): array
    {
        $inquiry = QuotationPresenter::load($quotation->inquiry);
        $quotation = $inquiry->quotations->firstOrFail('id', $quotation->id);
        $before = $inquiry->quotations->first(fn (Quotation $other): bool => $other->revision < $quotation->revision);
        $totals = QuotationTotals::of($quotation);
        $letter = $quotation->letters->first();
        $isPercent = $quotation->initial_payment_type === InitialPaymentType::Percent;

        return [
            ...self::card($quotation),
            // Sent back with the decision, so it is about the version on the page.
            'version' => $quotation->submitted_at?->getTimestamp(),
            'title' => $inquiry->title(),
            'sent' => $quotation->submitted_at === null ? null : LocalTime::since($quotation->submitted_at).' at '.LocalTime::clock($quotation->submitted_at),
            'before' => $before?->name(),
            'changes' => $before === null ? [] : self::changes($before, $quotation),
            'is_upload' => $quotation->source === QuotationSource::Upload,
            'items' => self::items($quotation),
            'cost' => self::cost($quotation, $totals),
            'total' => Money::signed($totals->total),
            'initial' => [
                'label' => 'Initial payment'.($isPercent ? ', '.self::plain($quotation->initial_payment_value).'%' : ''),
                'amount' => Money::signed($totals->initial),
            ],
            'balance' => Money::signed($totals->balance),
            'effect' => QuotationPresenter::effect($quotation),
            'valid_days' => $quotation->valid_days,
            'note' => $quotation->owner_note,
            'revision_reason' => $quotation->revision_reason,
            'letter' => $letter === null ? null : PrivateFiles::present($letter),
            'drawings' => array_values($quotation->drawings->map(fn (File $file): array => PrivateFiles::present($file))->all()),
        ];
    }

    /**
     * Each priced line. A finished file has none, so its projects are listed.
     *
     * @return list<array<string, mixed>>
     */
    private static function items(Quotation $quotation): array
    {
        $projects = $quotation->inquiry->projects->keyBy('id');

        if ($quotation->source === QuotationSource::Upload) {
            return array_values($projects->map(fn (InquiryProject $project): array => [
                'project' => $project->name,
                'text' => $project->application->name ?? $project->service->name,
                'photo' => QuotationPresenter::photo($project),
                'preorder' => false,
                'amount' => null,
            ])->all());
        }

        return array_values($quotation->items->map(function (QuotationItem $item) use ($projects): array {
            $project = $projects->get($item->inquiry_project_id);

            return [
                'project' => $item->project_name,
                'text' => $item->name.', '.self::quantity($item).($item->is_preorder && $item->expected_on !== null ? ', arrives '.$item->expected_on->format('M j, Y') : ''),
                'photo' => $project === null ? null : QuotationPresenter::photo($project),
                'preorder' => $item->is_preorder,
                'amount' => Money::signed(QuotationTotals::amount($item)),
            ];
        })->all());
    }

    /**
     * What it adds up, above the total.
     *
     * @return list<array{label: string, amount: string}>
     */
    private static function cost(Quotation $quotation, QuotationTotals $totals): array
    {
        if ($quotation->source === QuotationSource::Upload) {
            return [];
        }

        $rows = [[self::projects($quotation), $totals->subtotal]];

        if ($totals->discount > 0) {
            $rows[] = ['Discount, '.self::plain($quotation->discount).'%', -$totals->discount];
        }

        foreach (self::fees($quotation) as $label => $amount) {
            $rows[] = [$label, $amount];
        }

        $rows[] = ['VAT, '.self::plain($quotation->vat_rate).'%', $totals->vat];

        return array_map(fn (array $row): array => ['label' => (string) $row[0], 'amount' => Money::signed($row[1])], $rows);
    }

    /**
     * What is different from the revision before: the lines that changed, then
     * what the quotation adds up to.
     *
     * @return list<array{label: string, old: string, new: string, change: string}>
     */
    private static function changes(Quotation $before, Quotation $quotation): array
    {
        [$old, $new] = [QuotationTotals::of($before), QuotationTotals::of($quotation)];
        $total = self::money('Total', $old->total, $new->total);

        // A finished file says only its total, so there is nothing else to compare.
        if ($before->source === QuotationSource::Upload || $quotation->source === QuotationSource::Upload) {
            return [$total];
        }

        $rows = self::changedItems($before, $quotation);
        $rows[] = self::money(self::projects($quotation), $old->subtotal, $new->subtotal);

        if ($old->discount > 0 || $new->discount > 0) {
            [$was, $is] = [self::plain($before->discount), self::plain($quotation->discount)];
            $rows[] = self::money($was === $is ? "Discount, {$is}%" : "Discount, {$was}% to {$is}%", -$old->discount, -$new->discount);
        }

        [$oldFees, $newFees] = [self::fees($before), self::fees($quotation)];

        foreach (array_unique([...array_keys($oldFees), ...array_keys($newFees)]) as $label) {
            if (($oldFees[$label] ?? 0) !== ($newFees[$label] ?? 0)) {
                $rows[] = self::money((string) $label, $oldFees[$label] ?? 0, $newFees[$label] ?? 0);
            }
        }

        $rows[] = self::money('VAT, '.self::plain($quotation->vat_rate).'%', $old->vat, $new->vat);
        $rows[] = $total;

        if ($old->initial * $new->total !== $new->initial * $old->total) {
            $rows[] = self::money('Initial payment', $old->initial, $new->initial);
        }

        return $rows;
    }

    /** @return list<array{label: string, old: string, new: string, change: string}> */
    private static function changedItems(Quotation $before, Quotation $quotation): array
    {
        $rows = [];
        $left = $before->items->keyBy('id');

        // A project with one line goes by its name, as Sales and the client call it.
        $label = fn (QuotationItem $item, Quotation $in): string => $in->items->where('project_name', $item->project_name)->count() > 1
            ? "{$item->project_name}, {$item->name}"
            : $item->project_name;

        foreach ($quotation->items as $item) {
            $old = $left->first(fn (QuotationItem $row): bool => $item->inquiry_item_id !== null
                ? $row->inquiry_item_id === $item->inquiry_item_id
                : $row->inquiry_item_id === null && $row->inquiry_project_id === $item->inquiry_project_id && $row->name === $item->name);

            if ($old === null) {
                $rows[] = ['label' => $label($item, $quotation), 'old' => 'None', 'new' => $item->name.', '.self::quantity($item), 'change' => 'Added'];

                continue;
            }

            $left->forget($old->id);

            if ($old->unit !== $item->unit) {
                $rows[] = ['label' => $label($item, $quotation), 'old' => self::quantity($old), 'new' => self::quantity($item), 'change' => 'Changed'];
            } elseif ($old->quantity !== $item->quantity) {
                $change = Money::centavos($item->quantity) - Money::centavos($old->quantity);
                $rows[] = [
                    'label' => $label($item, $quotation),
                    'old' => self::quantity($old),
                    'new' => self::quantity($item),
                    'change' => ($change < 0 ? '−' : '+').self::plain(Money::decimal(abs($change)))." {$item->unit->value}",
                ];
            }

            if ($old->unit_price !== $item->unit_price) {
                $rows[] = self::money($label($item, $quotation).', unit price', Money::centavos($old->unit_price), Money::centavos($item->unit_price));
            }

            if ($old->is_preorder !== $item->is_preorder || $old->expected_on?->format('Y-m-d') !== $item->expected_on?->format('Y-m-d')) {
                $stock = fn (QuotationItem $row): string => $row->is_preorder ? 'Preorder'.($row->expected_on === null ? '' : ', '.$row->expected_on->format('M j, Y')) : 'Not a preorder';
                $rows[] = ['label' => $label($item, $quotation), 'old' => $stock($old), 'new' => $stock($item), 'change' => 'Changed'];
            }
        }

        foreach ($left as $item) {
            $rows[] = ['label' => $label($item, $before), 'old' => $item->name.', '.self::quantity($item), 'new' => 'None', 'change' => 'Removed'];
        }

        return $rows;
    }

    /** @return array{label: string, old: string, new: string, change: string} */
    private static function money(string $label, int $old, int $new): array
    {
        return [
            'label' => $label,
            'old' => Money::signed($old),
            'new' => Money::signed($new),
            'change' => $old === $new ? 'Same' : ($new > $old ? '+' : '').Money::signed($new - $old),
        ];
    }

    /**
     * Fees by name, in centavos.
     *
     * @return array<string, int>
     */
    private static function fees(Quotation $quotation): array
    {
        return $quotation->fees
            ->groupBy(fn (QuotationFee $fee): string => $fee->type === QuotationFeeType::Other ? ($fee->description ?: 'Other') : ucfirst($fee->type->value))
            ->map(fn (Collection $fees): int => (int) $fees->sum(fn (QuotationFee $fee): int => Money::centavos($fee->amount)))
            ->all();
    }

    /** "Three projects" */
    private static function projects(Quotation $quotation): string
    {
        $count = $quotation->items->pluck('project_name')->unique()->count();

        return match ($count) {
            1 => 'One project',
            2 => 'Two projects',
            3 => 'Three projects',
            4 => 'Four projects',
            5 => 'Five projects',
            default => 'Projects',
        };
    }

    private static function quantity(QuotationItem $item): string
    {
        return self::plain($item->quantity)." {$item->unit->value}";
    }

    /** "5.20" as people write it: "5.2". */
    private static function plain(?string $value): string
    {
        return $value === null ? '0' : rtrim(rtrim($value, '0'), '.');
    }
}
