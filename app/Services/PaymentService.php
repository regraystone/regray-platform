<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\ActionBlocked;
use App\Jobs\CloseCheckouts;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\Payment;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\PaymentLedger;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Payment requests and the money clients pay. Every change holds the inquiry's
 * row, so two people, or a person and PayMongo, never count the same money
 * twice.
 */
class PaymentService
{
    public const string RECEIPT = 'receipt';

    public const string INVOICE = 'invoice';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly WorkNotifier $notifier,
        private readonly InquiryService $inquiries,
        private readonly ConversationService $chats,
        private readonly PrivateFiles $files,
        private readonly BillingStatement $statement,
        private readonly OpenRequests $openRequests,
    ) {}

    /** Asks the client for what is due, with a billing statement. */
    public function request(Inquiry $inquiry, User $by): PaymentRequest
    {
        return DB::transaction(function () use ($inquiry, $by): PaymentRequest {
            $inquiry = $this->locked($inquiry);
            $ledger = PaymentLedger::of($inquiry);
            $due = $ledger->due();

            if ($ledger->request !== null) {
                throw new ActionBlocked("The client was already asked to pay for {$inquiry->reference}.");
            }

            if ($ledger->clearing !== null) {
                throw new ActionBlocked('A check for this inquiry is still clearing. Confirm it first.');
            }

            if ($due === null || $ledger->quotation === null) {
                throw new ActionBlocked("{$inquiry->reference} has nothing to pay now.");
            }

            $request = $ledger->quotation->paymentRequests()->create([
                'type' => $due['type'],
                'amount' => Money::decimal($due['amount']),
                'requested_by' => $by->id,
            ]);
            $request->update(['billing_file_id' => $this->statement->store($request, $inquiry, $ledger)->id]);
            $inquiry->unsetRelation('paymentRequests');

            $this->audit->record($by, 'payment.requested', $inquiry, [
                'type' => [null, $due['type']],
                'amount' => [null, $request->amount],
                'balance' => [null, Money::decimal($ledger->balance())],
            ]);

            if ($inquiry->conversation !== null) {
                $this->chats->postCard($inquiry->conversation, "Payment request, {$due['type']->label()}", $request);
            }

            $this->notifier->paymentRequested($request, $inquiry, $by);

            return $request;
        });
    }

    /**
     * Records money received in person. A check counts only once it clears.
     *
     * @param  array{method: PaymentMethod, amount: int, reference_number: string, received_on: string, cleared_on?: string|null, receipt?: UploadedFile|null, invoice?: UploadedFile|null}  $data  The amount is in centavos.
     */
    public function record(PaymentRequest $request, User $by, array $data): Payment
    {
        return DB::transaction(function () use ($request, $by, $data): Payment {
            $inquiry = $this->locked($request->quotation->inquiry);
            $ledger = PaymentLedger::of($inquiry);

            if ($ledger->request?->is($request) !== true) {
                throw new ActionBlocked('This payment request is no longer open.');
            }

            if ($ledger->clearing !== null) {
                throw new ActionBlocked('A check for this inquiry is still clearing. Confirm or correct it first.');
            }

            if (! in_array($data['amount'], $ledger->payable(), true)) {
                throw new ActionBlocked('The client pays '.implode(' or ', array_map(Money::signed(...), $ledger->payable())).'.');
            }

            $isCheck = $data['method'] === PaymentMethod::Check;
            $payment = $request->payments()->create([
                'method' => $data['method'],
                'amount' => Money::decimal($data['amount']),
                'reference_number' => $data['reference_number'],
                'received_at' => self::moment($data['received_on']),
                'confirmed_at' => match (true) {
                    ! $isCheck => now(),
                    filled($data['cleared_on'] ?? null) => self::moment((string) $data['cleared_on']),
                    default => null,
                },
                'recorded_by' => $by->id,
            ]);
            $this->keepFiles($payment, $inquiry, $by, $data);

            $this->audit->record($by, 'payment.recorded', $inquiry, [
                'amount' => [null, $payment->amount],
                'method' => [null, $payment->method],
                'reference_number' => [null, $payment->reference_number],
                'received' => [null, $data['received_on']],
            ]);

            if ($payment->confirmed_at !== null) {
                $this->confirmed($payment, $inquiry, $ledger, $by);
            }

            return $payment;
        });
    }

    /**
     * The bank cleared a check, so it counts now.
     *
     * @param  array{cleared_on: string, receipt?: UploadedFile|null, invoice?: UploadedFile|null}  $data
     */
    public function clear(Payment $payment, User $by, array $data): void
    {
        DB::transaction(function () use ($payment, $by, $data): void {
            $inquiry = $this->locked($payment->request->quotation->inquiry);
            $ledger = PaymentLedger::of($inquiry);

            if ($ledger->clearing?->is($payment) !== true) {
                throw new ActionBlocked('This check was already confirmed or corrected.');
            }

            $payment = $ledger->clearing;
            $this->keepFiles($payment, $inquiry, $by, $data);

            if ($payment->receipt_file_id === null) {
                throw new ActionBlocked('Attach the receipt first.');
            }

            $payment->update(['confirmed_at' => self::moment($data['cleared_on'])]);
            $this->confirmed($payment, $inquiry, $ledger, $by);
        });
    }

    /**
     * Puts a new entry in the place of a wrong one, which stays in the
     * history. An amount of zero means no money came in, such as a check that
     * bounced.
     *
     * @param  array{amount: int, reference_number: string, received_on: string, reason: string, receipt?: UploadedFile|null}  $data  The amount is in centavos.
     */
    public function correct(Payment $payment, User $by, array $data): Payment
    {
        return DB::transaction(function () use ($payment, $by, $data): Payment {
            $inquiry = $this->locked($payment->request->quotation->inquiry);
            $payment = Payment::query()->with(['correction', 'refunds'])->findOrFail($payment->id);
            $before = PaymentLedger::of($inquiry);
            $counted = $payment->confirmed_at === null ? 0 : Money::centavos($payment->amount);

            if ($payment->method->isOnline()) {
                throw new ActionBlocked('PayMongo confirmed this payment, so it cannot be corrected.');
            }

            if ($payment->correction !== null) {
                throw new ActionBlocked('This payment was already corrected.');
            }

            if (in_array($inquiry->status, [InquiryStatus::ForRefund, InquiryStatus::Cancelled], true) || $payment->refunds->whereNull('failed_at')->isNotEmpty()) {
                throw new ActionBlocked('This payment is part of a refund, so it cannot be corrected.');
            }

            if ($data['amount'] > $before->balance() + $counted) {
                throw new ActionBlocked('That is more than the client has to pay, which is '.Money::signed($before->balance() + $counted).'.');
            }

            $correction = $payment->request->payments()->create([
                'method' => $payment->method,
                'amount' => Money::decimal($data['amount']),
                'reference_number' => $data['reference_number'],
                'received_at' => self::moment($data['received_on']),
                'confirmed_at' => $data['amount'] === 0 ? now() : $payment->confirmed_at,
                'recorded_by' => $by->id,
                'receipt_file_id' => $payment->receipt_file_id,
                'invoice_file_id' => $payment->invoice_file_id,
                'corrects_payment_id' => $payment->id,
            ]);
            $this->keepFiles($correction, $inquiry, $by, $data);

            $inquiry->unsetRelation('paymentRequests')->load(PaymentLedger::LOAD);
            $after = PaymentLedger::of($inquiry);

            $this->audit->record($by, 'payment.corrected', $inquiry, [
                'amount' => [$payment->amount, $correction->amount],
                ...($payment->reference_number === $correction->reference_number ? [] : ['reference_number' => [$payment->reference_number, $correction->reference_number]]),
                'balance' => [Money::decimal($before->balance()), Money::decimal($after->balance())],
            ], $data['reason']);
            $this->settle($inquiry, $before->status(), isCorrection: true);

            return $correction;
        });
    }

    /** Adds the receipt or the BIR invoice of a payment that has none yet, or a better copy. */
    public function attach(Payment $payment, User $by, string $kind, UploadedFile $upload): void
    {
        DB::transaction(function () use ($payment, $by, $kind, $upload): void {
            $inquiry = $this->locked($payment->request->quotation->inquiry);
            $this->keepFiles($payment->refresh(), $inquiry, $by, [$kind => $upload]);
        });
    }

    /** Reminds the client of an open request, and Sales too. Without a person, the system does it. */
    public function remind(PaymentRequest $request, ?User $by): void
    {
        DB::transaction(function () use ($request, $by): void {
            $inquiry = $this->locked($request->quotation->inquiry);
            $ledger = PaymentLedger::of($inquiry);
            $open = $ledger->request;

            if ($open === null || $open->isNot($request)) {
                throw new ActionBlocked('This payment request is no longer open.');
            }

            if ($open->reminded_at !== null && LocalTime::from($open->reminded_at)->isSameDay(LocalTime::now())) {
                throw new ActionBlocked('The client was already reminded today.');
            }

            $open->update(['reminded_at' => now()]);
            $this->audit->record($by, 'payment.reminded', $inquiry, ['type' => [null, $open->type], 'amount' => [null, Money::decimal($ledger->due()['amount'] ?? 0)]]);
            $this->notifier->paymentReminder($open, $inquiry, $ledger, $by);
        });
    }

    /**
     * Counts a payment that was just confirmed: by Accounting, or by PayMongo
     * when there is no person.
     *
     * @param  PaymentLedger  $before  As it was without the payment.
     */
    public function confirmed(Payment $payment, Inquiry $inquiry, PaymentLedger $before, ?User $by): void
    {
        $inquiry->unsetRelation('paymentRequests')->load(PaymentLedger::LOAD);
        $after = PaymentLedger::of($inquiry);

        $this->audit->record($by, 'payment.confirmed', $inquiry, [
            'amount' => [null, $payment->amount],
            'method' => [null, $payment->method],
            'balance' => [Money::decimal($before->balance()), Money::decimal($after->balance())],
        ]);
        $this->settle($inquiry, $before->status());
        $completesInitial = $before->net() < $before->initial && $after->net() >= $after->initial
            && in_array($inquiry->status, InquiryStatus::paidAndWaiting(), true);

        if ($inquiry->conversation !== null) {
            $this->chats->postCard($inquiry->conversation, 'Payment received, '.Money::pesos($payment->amount), $payment);
        }

        $this->notifier->paymentConfirmed($payment, $inquiry, $after, $by, $completesInitial);

        // Nobody can pay the same request twice.
        if ($after->request?->id !== $payment->payment_request_id) {
            CloseCheckouts::dispatch($payment->payment_request_id)->afterCommit();
        }
    }

    /**
     * The client approved a revision. It replaces what they were asked to pay
     * before, and what they already paid counts for it.
     */
    public function quotationAccepted(Inquiry $inquiry, ?PaymentStatus $before): void
    {
        $this->openRequests->cancel($inquiry, null);
        $inquiry->load(PaymentLedger::LOAD);
        $this->settle($inquiry, $before);
    }

    /** Loads the inquiry with everything a payment touches, held until the transaction ends. */
    public function locked(Inquiry $inquiry): Inquiry
    {
        return Inquiry::query()->lockForUpdate()->with([
            ...PaymentLedger::LOAD, 'client.user', 'client.lead.owner', 'staff.user', 'projects', 'conversation', 'statusHistory',
        ])->findOrFail($inquiry->id);
    }

    /** Brings the inquiry's status in line with what was paid. The system does this, not a person. */
    public function settle(Inquiry $inquiry, ?PaymentStatus $before, bool $isCorrection = false): void
    {
        $ledger = PaymentLedger::of($inquiry);
        $hasInitial = $ledger->net() > 0 && $ledger->net() >= $ledger->initial;
        $isPaid = in_array($inquiry->status, [InquiryStatus::PartiallyPaid, InquiryStatus::FullyPaid], true);

        // They can still pay the quotation in force while a revision is worked on.
        $isWaiting = in_array($inquiry->status, [InquiryStatus::AwaitingPayment, ...InquiryStatus::beforeApproval()], true);

        $status = match (true) {
            $hasInitial && ($isWaiting || $isPaid) => $ledger->balance() === 0 ? InquiryStatus::FullyPaid : InquiryStatus::PartiallyPaid,
            // A revision can ask for a higher initial payment. The inquiry keeps its place until it is paid.
            $isPaid => $isCorrection ? InquiryStatus::AwaitingPayment : InquiryStatus::PartiallyPaid,
            // Past the order check, only the payment status changes.
            default => $inquiry->status,
        };

        if ($ledger->status() !== $before) {
            $this->audit->record(null, 'payment.status_changed', $inquiry, ['payment_status' => [$before, $ledger->status()]]);
        }

        if ($status !== $inquiry->status) {
            $this->inquiries->changeStatus($inquiry, $status, null);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function keepFiles(Payment $payment, Inquiry $inquiry, User $by, array $data): void
    {
        foreach ([self::RECEIPT, self::INVOICE] as $kind) {
            $upload = $data[$kind] ?? null;

            if (! $upload instanceof UploadedFile) {
                continue;
            }

            $old = $payment->{"{$kind}_file_id"} === null ? null : File::query()->find($payment->{"{$kind}_file_id"});
            $file = $this->files->store($upload, 'payments', $by);
            $payment->update(["{$kind}_file_id" => $file->id]);
            $payment->unsetRelation($kind);
            $this->audit->record($by, $old === null ? 'file.added' : 'file.replaced', $inquiry, ['file' => [$old?->original_name, $file->original_name]]);
        }
    }

    /** A day typed by Accounting: now when it is today, and else noon, so it is that day everywhere. */
    public static function moment(string $day): CarbonImmutable
    {
        $now = LocalTime::now();

        return $day === $now->format('Y-m-d') ? $now->utc() : LocalTime::parse($day, '12:00')->utc();
    }
}
