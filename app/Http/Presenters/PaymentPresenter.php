<?php

namespace App\Http\Presenters;

use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRequestType;
use App\Enums\PaymentStepType;
use App\Enums\RefundDecision;
use App\Enums\RefundType;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\Payment;
use App\Models\PaymentRequest;
use App\Models\QuotationPaymentStep;
use App\Models\Refund;
use App\Models\RefundPayment;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\PaymentLedger;
use App\Support\QuotationTotals;
use App\Support\RefundPlan;

/** Money as the staff pages show it. */
class PaymentPresenter
{
    /** What money() reads besides PaymentLedger::LOAD. */
    public const array MORE = [
        'paymentRequests.billingFile', 'quotations.createdBy', 'paymentRequests.payments.receipt', 'paymentRequests.payments.invoice', 'paymentRequests.payments.recordedBy',
        'refunds.requestedBy', 'refunds.decidedBy', 'refunds.payments.proof', 'refunds.payments.payment.checkout',
    ];

    /** @return array{label: string, tone: string}|null */
    public static function status(PaymentLedger $ledger): ?array
    {
        $status = $ledger->status();

        return $status === null ? null : ['label' => $status->label(), 'tone' => $status->tone()];
    }

    /**
     * The money of one inquiry. Null until the client approves a quotation.
     *
     * @return array<string, mixed>|null
     */
    public static function money(Inquiry $inquiry): ?array
    {
        $ledger = PaymentLedger::of($inquiry);

        if ($ledger->quotation === null) {
            return null;
        }

        $payments = $inquiry->paymentRequests->flatMap(fn (PaymentRequest $request): array => $request->payments->all())
            // A payment page that nobody paid is not a payment.
            ->filter(fn (Payment $payment): bool => $payment->confirmed_at !== null || ! $payment->method->isOnline())
            ->sortByDesc('id');
        $corrected = $payments->pluck('corrects_payment_id')->filter();

        return [
            'status' => self::status($ledger),
            'total' => Money::signed($ledger->total),
            'received' => Money::signed($ledger->received),
            'refunded' => $ledger->refunded === 0 ? null : Money::signed($ledger->refunded),
            // Nothing is owed any more once it is cancelled.
            'balance' => in_array($inquiry->status, [InquiryStatus::Cancelled, InquiryStatus::ForRefund], true) ? null : Money::signed($ledger->balance()),
            'due' => self::due($ledger),
            'steps' => self::steps($inquiry, $ledger),
            'schedule_by' => 'Set by '.($ledger->quotation->createdBy->name ?? 'Sales')." on {$ledger->quotation->name()}",
            'payments' => array_values($payments->map(fn (Payment $payment): array => self::payment($payment, $inquiry, $corrected->contains($payment->id)))->all()),
            'refunds' => array_values($inquiry->refunds->sortByDesc('id')->map(fn (Refund $refund): array => self::refund($refund))->all()),
        ];
    }

    /**
     * What the client has to pay now, and what Accounting can do about it:
     * send the next step's bill, or record what was paid on the open one.
     *
     * @return array<string, mixed>|null
     */
    public static function due(PaymentLedger $ledger): ?array
    {
        $due = $ledger->due();

        if ($due === null) {
            return null;
        }

        $request = $ledger->request;
        $statement = $request?->billingFile;
        $after = $ledger->balance() - $due['amount'];
        $next = $after <= 0 || $ledger->quotation === null ? null : $ledger->quotation->paymentSteps->first(fn (QuotationPaymentStep $row): bool => $row->position > ($due['step']->position ?? 0));

        return [
            'label' => $request?->name() ?? ($due['type'] === PaymentRequestType::AddedInitial ? 'Added initial payment' : ($due['step']->name ?? 'Payment')),
            'step' => self::stepOf($ledger, $due['step'], $due['type']),
            'amount' => Money::signed($due['amount']),
            'everything' => Money::signed($ledger->balance()),
            'received' => Money::signed($ledger->net()),
            'after' => $next === null ? null : 'After this, '.Money::signed($after).' is left, for step '.$next->position.', '.$next->name.'.',
            'note' => self::note($ledger),
            'is_late' => ($request?->daysLate() ?? 0) > 0,
            'billed' => $request === null ? null : LocalTime::shortDay($request->created_at),
            'statement' => $statement === null ? null : PrivateFiles::present($statement),
            'can_send' => $request === null,
            'can_remind' => $request !== null
                && ($request->reminded_at === null || ! LocalTime::from($request->reminded_at)->isSameDay(LocalTime::now())),
            'reminded' => $request?->reminded_at === null ? null : LocalTime::since($request->reminded_at),
            'request' => $request === null ? null : [
                'id' => $request->id,
                'amount' => Money::decimal($due['amount']),
                'everything' => Money::decimal($ledger->balance()),
            ],
        ];
    }

    /**
     * The step and its place in the schedule: "2 of 3, Upon delivery (30%)".
     *
     * @return array{position: int, count: int, name: string, share: string|null}
     */
    private static function stepOf(PaymentLedger $ledger, ?QuotationPaymentStep $step, PaymentRequestType $type): array
    {
        $count = $ledger->quotation?->paymentSteps->count() ?? 1;

        return [
            'position' => $step->position ?? 1,
            'count' => $count,
            'name' => $type === PaymentRequestType::AddedInitial ? 'Added initial payment' : ($step->name ?? 'Payment'),
            'share' => match (true) {
                $step === null, $type === PaymentRequestType::AddedInitial => null,
                $step->position === $count => 'What is left',
                $step->value_type === PaymentStepType::Percent => QuotationPresenter::input($step->value).'%',
                default => Money::pesos((string) $step->value),
            },
        ];
    }

    /**
     * The payment schedule, with how far each step is: paid, billed and
     * waiting, or not billed yet.
     *
     * @return list<array<string, mixed>>
     */
    public static function steps(Inquiry $inquiry, PaymentLedger $ledger): array
    {
        $quotation = $ledger->quotation;

        if ($quotation === null) {
            return [];
        }

        $amounts = QuotationTotals::stepsOf($quotation, $ledger->total);
        $last = $quotation->paymentSteps->count() - 1;
        $requests = $inquiry->paymentRequests->filter(fn (PaymentRequest $request): bool => $request->cancelled_at === null && $request->paymentStep !== null);

        return array_values($quotation->paymentSteps->values()->map(function (QuotationPaymentStep $step, int $index) use ($ledger, $amounts, $last, $requests): array {
            $request = $requests->last(fn (PaymentRequest $request): bool => $request->paymentStep?->position === $step->position);
            $isPaid = $request !== null && $request->isNot($ledger->request);
            $paid = $request?->payments->filter(fn (Payment $payment): bool => $ledger->payments->contains($payment))->last();

            return [
                'name' => "{$step->position}. {$step->name}",
                'share' => match (true) {
                    $last === 0 => 'Full payment',
                    $index === $last => 'What is left',
                    $step->value_type === PaymentStepType::Percent => QuotationPresenter::input($step->value).'% of the total',
                    default => 'A fixed amount',
                },
                'amount' => Money::signed($amounts[$index] ?? 0),
                'state' => match (true) {
                    $isPaid => ['label' => 'Paid', 'tone' => 'green'],
                    $request !== null => ['label' => 'Awaiting', 'tone' => 'amber'],
                    default => ['label' => 'Not billed', 'tone' => 'slate'],
                },
                'note' => match (true) {
                    $paid !== null && $isPaid => ($paid->received_at === null ? '' : LocalTime::shortDay($paid->received_at).', ').lcfirst($paid->howPaid()),
                    $request !== null && ! $isPaid => 'Billed '.LocalTime::since($request->created_at),
                    default => null,
                },
                'is_current' => $request !== null && ! $isPaid,
                'statement' => $request?->billingFile === null ? null : PrivateFiles::present($request->billingFile),
                'sent' => $request === null ? null : 'Sent '.LocalTime::shortDay($request->created_at),
            ];
        })->all());
    }

    /** @return array<string, mixed> */
    public static function payment(Payment $payment, Inquiry $inquiry, bool $isCorrected): array
    {
        $isNothing = Money::centavos($payment->amount) === 0;

        return [
            'id' => $payment->id,
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'amount' => Money::pesos($payment->amount),
            'for' => $payment->request->name(),
            'how' => $payment->howPaid(),
            'number' => $payment->reference_number,
            'received' => $payment->received_at === null ? null : LocalTime::shortDay($payment->received_at),
            'confirmed' => match (true) {
                $payment->confirmed_at === null => null,
                $payment->method->isOnline() => LocalTime::clock($payment->confirmed_at).' by PayMongo',
                default => LocalTime::shortDay($payment->confirmed_at).($payment->recordedBy === null ? '' : " by {$payment->recordedBy->name}"),
            },
            'state' => match (true) {
                $isCorrected => ['label' => 'Corrected', 'tone' => 'slate'],
                $isNothing => ['label' => 'Not received', 'tone' => 'rose'],
                default => ['label' => 'Received', 'tone' => 'green'],
            },
            'is_correction' => $payment->corrects_payment_id !== null,
            'receipt' => self::file($payment->receipt),
            'invoice' => self::file($payment->invoice),
            // The BIR invoice is attached to every payment that counts.
            'needs_invoice' => ! $isCorrected && ! $isNothing && $payment->confirmed_at !== null && $payment->invoice === null,
            'can_correct' => ! $isCorrected && ! $isNothing && ! $payment->method->isOnline()
                && ! in_array($inquiry->status, [InquiryStatus::ForRefund, InquiryStatus::Cancelled], true)
                && $payment->refunds->whereNull('failed_at')->isEmpty(),
            'fields' => [
                'amount' => $payment->amount,
                'reference_number' => (string) $payment->reference_number,
                'received_on' => $payment->received_at === null ? '' : LocalTime::from($payment->received_at)->format('Y-m-d'),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function refund(Refund $refund): array
    {
        return [
            'id' => $refund->id,
            'amount' => Money::pesos($refund->amount),
            'why' => $refund->type === RefundType::Cancellation ? 'Cancelled inquiry' : 'Lower revision',
            'state' => self::refundState($refund),
            'reason' => $refund->reason,
            'requested' => trim(($refund->requestedBy === null ? '' : "{$refund->requestedBy->name}, ").LocalTime::shortDay($refund->created_at)),
            'decided' => $refund->decided_at === null ? null : trim(($refund->decidedBy === null ? '' : "{$refund->decidedBy->name}, ").LocalTime::shortDay($refund->decided_at)),
            'decision_reason' => $refund->decision_reason,
            'parts' => array_values($refund->payments->map(fn (RefundPayment $row): array => self::part($row))->all()),
        ];
    }

    /** @return array{label: string, tone: string} */
    public static function refundState(Refund $refund): array
    {
        return match (true) {
            $refund->decision === null => ['label' => 'Waiting for the owner', 'tone' => 'amber'],
            $refund->decision === RefundDecision::Declined => ['label' => 'Declined', 'tone' => 'rose'],
            Money::centavos($refund->amount) === 0 => ['label' => 'Nothing to pay back', 'tone' => 'slate'],
            $refund->isPaid() => ['label' => 'Paid back', 'tone' => 'green'],
            $refund->left() <= 0 => ['label' => 'PayMongo is sending it', 'tone' => 'blue'],
            default => ['label' => 'To pay', 'tone' => 'amber'],
        };
    }

    /**
     * How Accounting pays back an approved refund.
     *
     * @return array<string, mixed>
     */
    public static function payout(Refund $refund, Inquiry $inquiry): array
    {
        $plan = RefundPlan::of($refund, PaymentLedger::of($inquiry));
        $byHand = $plan->byHand();

        return [
            ...self::refund($refund),
            'client' => $inquiry->client->full_name,
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'left' => Money::signed($refund->left()),
            'online' => array_map(fn (array $part): array => [
                'how' => $part['payment']->howPaid().($part['payment']->received_at === null ? '' : ', paid '.LocalTime::shortDay($part['payment']->received_at)),
                'paid' => trim(($inquiry->paymentRequests->firstWhere('id', $part['payment']->payment_request_id)?->name() ?? '').', '.Money::pesos($part['payment']->amount).' online', ', '),
                'amount' => Money::signed($part['amount']),
                'refused' => $part['refused'],
            ], $plan->online),
            'paid' => Money::pesos(Money::decimal(PaymentLedger::of($inquiry)->received)),
            'is_cancellation' => $refund->type === RefundType::Cancellation,
            'online_total' => $plan->online === [] ? null : Money::signed(RefundPlan::sum($plan->online)),
            'by_hand' => $byHand === [] ? null : Money::signed(RefundPlan::sum($byHand)),
        ];
    }

    /** @return list<array{value: string, label: string}> */
    public static function methods(PaymentMethod ...$methods): array
    {
        return array_values(array_map(fn (PaymentMethod $method): array => ['value' => $method->value, 'label' => $method->label()], $methods));
    }

    /** @return array<string, mixed> */
    private static function part(RefundPayment $row): array
    {
        return [
            'id' => $row->id,
            'how' => $row->method->isOnline() ? "Back to {$row->payment->howPaid()}" : $row->method->label(),
            'amount' => Money::pesos($row->amount),
            'number' => $row->reference_number,
            'when' => match (true) {
                $row->paid_at !== null => LocalTime::shortDay($row->paid_at),
                $row->failed_at !== null => 'PayMongo refused it',
                default => 'PayMongo is sending it',
            },
            'failed' => $row->failed_at !== null,
            'proof' => self::file($row->proof),
        ];
    }

    private static function note(PaymentLedger $ledger): string
    {
        $request = $ledger->request;
        $late = $request?->daysLate() ?? 0;

        return match (true) {
            $request === null => 'Not billed yet',
            $late > 0 => "{$late} ".($late === 1 ? 'day' : 'days').' late',
            $request->isInitial() && $ledger->quotation?->isPastValidity() => 'Quotation expired',
            $ledger->onlineExpired() => 'Online payment expired',
            $request->dueOn() !== null => 'Due '.LocalTime::shortDay($request->dueOn()),
            default => 'Billed '.LocalTime::shortDay($request->created_at),
        };
    }

    /** @return array<string, mixed>|null */
    private static function file(?File $file): ?array
    {
        return $file === null ? null : PrivateFiles::present($file);
    }
}
