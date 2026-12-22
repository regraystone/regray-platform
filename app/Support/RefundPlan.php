<?php

namespace App\Support;

use App\Enums\RefundDecision;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\RefundPayment;

/**
 * How what is left of a refund goes back, in centavos. An online payment goes
 * back through PayMongo to the same card or e-wallet, and the rest by bank
 * transfer or check. When PayMongo refuses one, it can go either way.
 */
final readonly class RefundPlan
{
    /**
     * @param  list<array{payment: Payment, amount: int, refused: bool}>  $online
     * @param  list<array{payment: Payment, amount: int}>  $other
     */
    private function __construct(public array $online, public array $other) {}

    public static function of(Refund $refund, PaymentLedger $ledger): self
    {
        $left = $refund->decision === RefundDecision::Approved ? $refund->left() : 0;
        $online = [];
        $other = [];

        // Online payments come first, since those go back the way they came.
        foreach ($ledger->payments->sortByDesc(fn (Payment $payment): bool => $payment->method->isOnline()) as $payment) {
            $amount = min($left, $payment->unreturned());

            if ($amount <= 0) {
                continue;
            }

            $left -= $amount;

            if ($payment->method->isOnline()) {
                $online[] = [
                    'payment' => $payment,
                    'amount' => $amount,
                    'refused' => $refund->payments->contains(fn (RefundPayment $row): bool => $row->payment_id === $payment->id && $row->failed_at !== null),
                ];
            } else {
                $other[] = ['payment' => $payment, 'amount' => $amount];
            }
        }

        return new self($online, $other);
    }

    /** @return list<array{payment: Payment, amount: int}> */
    public function byHand(): array
    {
        $refused = array_filter($this->online, fn (array $part): bool => $part['refused']);

        return [...$this->other, ...array_map(fn (array $part): array => ['payment' => $part['payment'], 'amount' => $part['amount']], array_values($refused))];
    }

    /** @param  list<array{payment: Payment, amount: int, ...}>  $parts */
    public static function sum(array $parts): int
    {
        return array_sum(array_column($parts, 'amount'));
    }
}
