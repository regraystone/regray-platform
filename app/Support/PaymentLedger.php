<?php

namespace App\Support;

use App\Enums\CheckoutStatus;
use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRequestType;
use App\Enums\PaymentStatus;
use App\Enums\RefundDecision;
use App\Enums\RefundType;
use App\Models\Inquiry;
use App\Models\Payment;
use App\Models\PaymentRequest;
use App\Models\Quotation;
use App\Models\Refund;
use Illuminate\Support\Collection;

/**
 * What an inquiry costs, what the client paid and what is left, in centavos.
 * Worked out from the approved quotation, the payments and the refunds each
 * time, so it can never disagree with them.
 */
final readonly class PaymentLedger
{
    /** What it reads. */
    public const array LOAD = ['quotations.response', 'paymentRequests.payments.checkout', 'paymentRequests.payments.refunds', 'refunds.payments'];

    /**
     * @param  Quotation|null  $quotation  The revision in force.
     * @param  int  $received  What came in, before refunds.
     * @param  int  $refunded  What has gone back.
     * @param  int  $toRefund  What is approved to go back but has not yet.
     * @param  Collection<int, Payment>  $payments  Those that count, oldest first.
     * @param  PaymentRequest|null  $request  The one the client can pay now.
     * @param  Payment|null  $clearing  A check that has not cleared.
     */
    private function __construct(
        private Inquiry $inquiry,
        public ?Quotation $quotation,
        public int $total,
        public int $initial,
        public int $received,
        public int $refunded,
        public int $toRefund,
        public Collection $payments,
        public ?PaymentRequest $request,
        public ?Payment $clearing,
    ) {}

    public static function of(Inquiry $inquiry): self
    {
        $quotation = $inquiry->acceptedQuotation();
        $total = $quotation === null ? 0 : Money::centavos($quotation->total);

        $all = Collection::make($inquiry->paymentRequests->all())->flatMap(fn (PaymentRequest $request): array => $request->payments->all());
        $corrected = $all->pluck('corrects_payment_id')->filter();
        $standing = $all->reject(fn (Payment $payment): bool => $corrected->contains($payment->id) || Money::centavos($payment->amount) === 0);
        $counted = $standing->whereNotNull('confirmed_at')->values();
        $approved = $inquiry->refunds->where('decision', RefundDecision::Approved);
        $refunded = (int) $approved->sum(fn (Refund $refund): int => $refund->paid());

        return new self(
            $inquiry,
            $quotation,
            $total,
            $quotation === null ? 0 : QuotationTotals::initialOf($quotation, $total),
            self::sum($counted),
            $refunded,
            (int) $approved->sum(fn (Refund $refund): int => Money::centavos($refund->amount)) - $refunded,
            $counted,
            $inquiry->paymentRequests->last(fn (PaymentRequest $request): bool => $request->cancelled_at === null
                && self::sum($counted->where('payment_request_id', $request->id)) < Money::centavos($request->amount)),
            $standing->first(fn (Payment $payment): bool => $payment->confirmed_at === null && $payment->method === PaymentMethod::Check),
        );
    }

    /** What Regray has of the client's money. */
    public function net(): int
    {
        return $this->received - $this->refunded;
    }

    public function balance(): int
    {
        return max(0, $this->total - $this->net());
    }

    /** What they can still get back: nothing that is already on its way. */
    public function refundable(): int
    {
        return max(0, $this->net() - $this->toRefund);
    }

    /** Null until the client approves a quotation. */
    public function status(): ?PaymentStatus
    {
        $isCancelled = $this->inquiry->refunds->contains(fn (Refund $refund): bool => $refund->type === RefundType::Cancellation
            && Money::centavos($refund->amount) > 0 && $refund->isPaid());

        return match (true) {
            $this->quotation === null => null,
            $isCancelled => PaymentStatus::Refunded,
            $this->net() <= 0 => PaymentStatus::Awaiting,
            $this->net() >= $this->total => PaymentStatus::FullyPaid,
            default => PaymentStatus::PartiallyPaid,
        };
    }

    /**
     * What the client has to pay now: what is left of the open request, or
     * else what Accounting can ask for.
     *
     * @return array{type: PaymentRequestType, amount: int}|null
     */
    public function due(): ?array
    {
        $status = $this->inquiry->status;

        if ($this->request !== null) {
            return [
                'type' => $this->request->type,
                'amount' => Money::centavos($this->request->amount) - self::sum($this->payments->where('payment_request_id', $this->request->id)),
            ];
        }

        if ($this->quotation === null || $this->balance() === 0 || in_array($status, [InquiryStatus::ForRefund, InquiryStatus::Cancelled, ...InquiryStatus::beforeApproval()], true)) {
            return null;
        }

        return match (true) {
            $status === InquiryStatus::Completed => ['type' => PaymentRequestType::Balance, 'amount' => $this->balance()],
            $this->net() >= $this->initial => null,
            default => [
                'type' => $status === InquiryStatus::AwaitingPayment ? PaymentRequestType::Initial : PaymentRequestType::AddedInitial,
                'amount' => $this->initial - $this->net(),
            ],
        };
    }

    /**
     * What a payment can be: what is due, or everything that is left.
     *
     * @return list<int>
     */
    public function payable(): array
    {
        $due = $this->due();

        return $due === null ? [] : array_values(array_unique([$due['amount'], max($due['amount'], $this->balance())]));
    }

    /** A balance that is past its last day. */
    public function isLate(): bool
    {
        return ($this->request?->daysLate() ?? 0) > 0;
    }

    /** The client's last try to pay online did not go through. */
    public function onlineExpired(): bool
    {
        $last = $this->request?->payments->filter(fn (Payment $payment): bool => $payment->checkout !== null)->last()?->checkout;

        return in_array($last?->status, [CheckoutStatus::Expired, CheckoutStatus::Failed], true);
    }

    /** What the client gets back when a revision with this total takes the place of the one in force. */
    public function excessOver(int $total): int
    {
        return max(0, $this->refundable() - $total);
    }

    /**
     * What a new revision changes for a client who already paid: what they
     * have to add to the initial payment now, or get back, and the balance
     * after that. Null when they paid nothing.
     *
     * @return array{paid: int, add: int, back: int, balance: int}|null
     */
    public function changeTo(Quotation $revision): ?array
    {
        $paid = $this->refundable();

        if ($paid === 0 || $this->quotation === null || $revision->revision <= $this->quotation->revision) {
            return null;
        }

        $total = Money::centavos($revision->total);
        $add = max(0, QuotationTotals::initialOf($revision, $total) - $paid);

        return ['paid' => $paid, 'add' => $add, 'back' => $this->excessOver($total), 'balance' => max(0, $total - $paid - $add)];
    }

    /** @param  Collection<int, Payment>  $payments */
    private static function sum(Collection $payments): int
    {
        return (int) $payments->sum(fn (Payment $payment): int => Money::centavos($payment->amount));
    }
}
