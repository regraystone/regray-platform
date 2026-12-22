<?php

namespace App\Http\Presenters;

use App\Enums\InitialPaymentType;
use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRequestType;
use App\Enums\RefundDecision;
use App\Enums\RefundType;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\Payment;
use App\Models\PaymentRequest;
use App\Models\Refund;
use App\Models\RefundPayment;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\PaymentLedger;
use App\Support\RefundPlan;

/** Money as the staff pages show it. */
class PaymentPresenter
{
    /** What money() reads besides PaymentLedger::LOAD. */
    public const array MORE = [
        'paymentRequests.billingFile', 'paymentRequests.payments.receipt', 'paymentRequests.payments.invoice', 'paymentRequests.payments.recordedBy',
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
            'payments' => array_values($payments->map(fn (Payment $payment): array => self::payment($payment, $inquiry, $corrected->contains($payment->id)))->all()),
            'refunds' => array_values($inquiry->refunds->sortByDesc('id')->map(fn (Refund $refund): array => self::refund($refund))->all()),
        ];
    }

    /**
     * What the client has to pay now, and what Accounting can do about it.
     *
     * @return array<string, mixed>|null
     */
    public static function due(PaymentLedger $ledger): ?array
    {
        $due = $ledger->due();
        $clearing = $ledger->clearing;

        if ($due === null && $clearing === null) {
            return null;
        }

        $request = $ledger->request;
        $late = $request?->daysLate() ?? 0;
        $statement = $request?->billingFile;

        return [
            'label' => $due === null ? 'Check' : $due['type']->label(),
            'for' => $due === null ? 'Check' : self::for($ledger, $due['type']),
            'amount' => Money::signed($due === null ? Money::centavos($clearing->amount) : $due['amount']),
            'note' => self::note($ledger),
            'is_late' => $late > 0,
            'statement' => $statement === null ? null : PrivateFiles::present($statement),
            'can_send' => $request === null && $clearing === null,
            'can_remind' => $request !== null && $clearing === null
                && ($request->reminded_at === null || ! LocalTime::from($request->reminded_at)->isSameDay(LocalTime::now())),
            'reminded' => $request?->reminded_at === null ? null : LocalTime::since($request->reminded_at),
            'request' => $request === null || $clearing !== null ? null : [
                'id' => $request->id,
                'amounts' => array_map(fn (int $amount): array => [
                    'value' => Money::decimal($amount),
                    'label' => Money::signed($amount).($amount === $due['amount'] ? ', '.lcfirst($request->type->label()) : ', everything that is left'),
                ], $ledger->payable()),
            ],
            'check' => $clearing === null ? null : self::check($clearing),
        ];
    }

    /** "Initial, 30%" or "Balance" */
    public static function for(PaymentLedger $ledger, PaymentRequestType $type): string
    {
        $quotation = $ledger->quotation;
        $percent = $quotation?->initial_payment_type === InitialPaymentType::Percent && $quotation->initial_payment_value !== null
            ? ', '.rtrim(rtrim($quotation->initial_payment_value, '0'), '.').'%'
            : '';

        return match ($type) {
            PaymentRequestType::Initial => "Initial{$percent}",
            PaymentRequestType::AddedInitial => 'Added initial',
            PaymentRequestType::Balance => 'Balance',
        };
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
            'for' => $payment->request->type->label(),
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
                $payment->confirmed_at === null => ['label' => 'Clearing', 'tone' => 'amber'],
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
                'how' => $part['payment']->howPaid(),
                'amount' => Money::signed($part['amount']),
                'refused' => $part['refused'],
            ], $plan->online),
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

    /** @return array<string, mixed> */
    private static function check(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'amount' => Money::pesos($payment->amount),
            'number' => $payment->reference_number,
            'received' => $payment->received_at === null ? null : LocalTime::shortDay($payment->received_at),
            'received_on' => $payment->received_at === null ? '' : LocalTime::from($payment->received_at)->format('Y-m-d'),
            'has_receipt' => $payment->receipt_file_id !== null,
        ];
    }

    private static function note(PaymentLedger $ledger): string
    {
        $request = $ledger->request;
        $late = $request?->daysLate() ?? 0;

        return match (true) {
            $ledger->clearing !== null => 'Check is clearing',
            $request === null => 'Not asked for yet',
            $late > 0 => "{$late} ".($late === 1 ? 'day' : 'days').' late',
            $request->type === PaymentRequestType::Initial && $ledger->quotation?->isPastValidity() => 'Quotation expired',
            $ledger->onlineExpired() => 'Online payment expired',
            $request->dueOn() !== null => 'Due '.LocalTime::shortDay($request->dueOn()),
            default => 'Asked '.LocalTime::since($request->created_at),
        };
    }

    /** @return array<string, mixed>|null */
    private static function file(?File $file): ?array
    {
        return $file === null ? null : PrivateFiles::present($file);
    }
}
