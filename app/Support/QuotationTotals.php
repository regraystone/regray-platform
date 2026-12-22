<?php

namespace App\Support;

use App\Enums\InitialPaymentType;
use App\Enums\QuotationSource;
use App\Models\Quotation;
use App\Models\QuotationFee;
use App\Models\QuotationItem;

/**
 * What a quotation adds up to, in centavos. The page adds it up the same way
 * while Sales types: see resources/js/lib/quotation-totals.ts.
 */
final readonly class QuotationTotals
{
    private function __construct(
        public int $subtotal,
        public int $discount,
        public int $fees,
        public int $vat,
        public int $total,
        public int $initial,
        public int $balance,
    ) {}

    /** Needs the items and fees. */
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

    /** The initial payment of a total, by the terms of the quotation. */
    public static function initialOf(Quotation $quotation, int $total): int
    {
        $value = $quotation->initial_payment_value;

        return min($total, $quotation->initial_payment_type === InitialPaymentType::Percent
            ? (int) round($total * (float) $value / 100)
            : Money::centavos($value));
    }

    private static function with(Quotation $quotation, int $subtotal, int $discount, int $fees, int $vat, int $total): self
    {
        $initial = self::initialOf($quotation, $total);

        return new self($subtotal, $discount, $fees, $vat, $total, $initial, $total - $initial);
    }
}
