<?php

namespace App\Support;

use App\Enums\PaymentStepType;
use App\Enums\QuotationSource;
use App\Models\Quotation;
use App\Models\QuotationFee;
use App\Models\QuotationItem;
use App\Models\QuotationPaymentStep;

/**
 * What a quotation adds up to, in centavos. The page adds it up the same way
 * while Sales types: see resources/js/lib/quotation-totals.ts.
 */
final readonly class QuotationTotals
{
    /**
     * @param  list<int>  $steps  What each step of the payment schedule comes to, first to last.
     */
    private function __construct(
        public int $subtotal,
        public int $discount,
        public int $fees,
        public int $vat,
        public int $total,
        public int $initial,
        public int $balance,
        public array $steps,
    ) {}

    /** Needs the items, fees and payment steps. */
    public static function of(Quotation $quotation): self
    {
        // A finished file says its own total.
        if ($quotation->source === QuotationSource::Upload) {
            return self::with($quotation, 0, 0, 0, 0, Money::centavos($quotation->total));
        }

        $subtotal = (int) $quotation->items->sum(fn (QuotationItem $item): int => self::amount($item));
        $discount = (int) round($subtotal * (float) $quotation->discount / 100);
        $fees = (int) $quotation->fees->sum(fn (QuotationFee $fee): int => Money::centavos($fee->amount));
        $vat = (int) round(($subtotal - $discount + $fees) * (float) $quotation->vat_rate / 100);

        return self::with($quotation, $subtotal, $discount, $fees, $vat, $subtotal - $discount + $fees + $vat);
    }

    public static function amount(QuotationItem $item): int
    {
        return (int) round((float) $item->quantity * Money::centavos($item->unit_price));
    }

    /** The initial payment of a total: the first step of the payment schedule. */
    public static function initialOf(Quotation $quotation, int $total): int
    {
        return self::stepsOf($quotation, $total)[0] ?? 0;
    }

    /**
     * What each step of the payment schedule comes to. The last step is what
     * is left, and no step goes past the total. Empty while there are no steps.
     *
     * @return list<int>
     */
    public static function stepsOf(Quotation $quotation, int $total): array
    {
        $steps = $quotation->paymentSteps->values();
        $amounts = [];
        $left = $total;

        foreach ($steps as $index => $step) {
            $amount = $index === $steps->count() - 1 ? $left : min($left, self::valueOf($step, $total));
            $amounts[] = $amount;
            $left -= $amount;
        }

        return $amounts;
    }

    /** What a step asks for, before it is held to what is left. */
    public static function valueOf(QuotationPaymentStep $step, int $total): int
    {
        return $step->value_type === PaymentStepType::Percent
            ? (int) round($total * (float) $step->value / 100)
            : Money::centavos($step->value);
    }

    private static function with(Quotation $quotation, int $subtotal, int $discount, int $fees, int $vat, int $total): self
    {
        $steps = self::stepsOf($quotation, $total);
        $initial = $steps[0] ?? 0;

        return new self($subtotal, $discount, $fees, $vat, $total, $initial, $total - $initial, $steps);
    }
}
