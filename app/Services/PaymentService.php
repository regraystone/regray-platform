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
use App\Models\Preorder;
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
        private readonly StockService $stock,
        private readonly MaterialReleaseService $release,
    ) {}

    /** What the client still has to pay of the initial payment, such as after a revision raised it, or null when it is paid. Needs PaymentLedger::LOAD. */
    public static function initialLeft(Inquiry $inquiry): ?string
    {
        $ledger = PaymentLedger::of($inquiry);

        return $ledger->net() < $ledger->initial
            ? 'Accounting has to confirm '.Money::signed($ledger->initial - $ledger->net()).' more of the initial payment first.'
            : null;
    }

    /**
     * Bills the client the next step of the payment schedule, with the
     * billing statement the system makes or Accounting's own file. The first
     * bill moves the inquiry to Awaiting payment, and whoever sends it joins
     * the group chat.
     */
    public function request(Inquiry $inquiry, User $by, ?UploadedFile $statement = null): PaymentRequest
    {
        return DB::transaction(function () use ($inquiry, $by, $statement): PaymentRequest {
            $inquiry = $this->locked($inquiry);
            $ledger = PaymentLedger::of($inquiry);
            $due = $ledger->due();

            if ($ledger->request !== null) {
                throw new ActionBlocked("{$inquiry->reference} already has a billing statement waiting to be paid.");
            }

            if ($due === null || $ledger->quotation === null) {
                throw new ActionBlocked("{$inquiry->reference} has nothing to pay now.");
            }

            $before = $ledger->status();
            $request = $ledger->quotation->paymentRequests()->create([
                'quotation_payment_step_id' => $due['step']?->id,
                'type' => $due['type'],
                'amount' => Money::decimal($due['amount']),
                'requested_by' => $by->id,
            ]);
            $file = $statement === null ? $this->statement->store($request, $inquiry, $ledger) : $this->files->store($statement, 'payments', $by);
            $request->update(['billing_file_id' => $file->id]);
            $inquiry->unsetRelation('paymentRequests')->load(PaymentLedger::LOAD);

            $this->audit->record($by, 'payment.requested', $inquiry, [
                'step' => [null, $request->name()],
                'amount' => [null, $request->amount],
                'balance' => [null, Money::decimal($ledger->balance())],
                ...($statement === null ? [] : ['file' => [null, $file->original_name]]),
            ]);

            if ($inquiry->isApprovedUnbilled()) {
                $this->inquiries->changeStatus($inquiry, InquiryStatus::AwaitingPayment, $by);
            }

            $this->recordStatus($inquiry, $before);
            $this->chats->join($inquiry->conversation, $by, 'Accounting');

            if ($inquiry->conversation !== null) {
                $this->chats->postCard($inquiry->conversation, "Billing statement, {$request->name()}", $request);
            }

            $this->notifier->paymentRequested($request, $inquiry, $by);

            return $request;
        });
    }

    /**
     * Records money received in person: the billed amount, or everything that
     * is left. A check counts once it is recorded; one that bounces is
     * corrected to zero.
     *
     * @param  array{method: PaymentMethod, amount: int, reference_number: string, received_on: string, invoice: UploadedFile, receipt?: UploadedFile|null}  $data  The amount is in centavos.
     */
    public function record(PaymentRequest $request, User $by, array $data): Payment
    {
        return DB::transaction(function () use ($request, $by, $data): Payment {
            $inquiry = $this->locked($request->quotation->inquiry);
            $ledger = PaymentLedger::of($inquiry);

            if ($ledger->request?->is($request) !== true) {
                throw new ActionBlocked('This billing statement is no longer open.');
            }

            if (! in_array($data['amount'], $ledger->payable(), true)) {
                throw new ActionBlocked('The client pays '.implode(' or ', array_map(Money::signed(...), $ledger->payable())).'.');
            }

            $payment = $request->payments()->create([
                'method' => $data['method'],
                'amount' => Money::decimal($data['amount']),
                'reference_number' => $data['reference_number'],
                'received_at' => self::moment($data['received_on']),
                'confirmed_at' => now(),
                'recorded_by' => $by->id,
            ]);
            $this->keepFiles($payment, $inquiry, $by, $data);

            $this->audit->record($by, 'payment.recorded', $inquiry, [
                'amount' => [null, $payment->amount],
                'method' => [null, $payment->method],
                'reference_number' => [null, $payment->reference_number],
                'received' => [null, $data['received_on']],
            ]);

            $this->confirmed($payment, $inquiry, $ledger, $by);

            return $payment;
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

            // Without its initial payment it holds no stock and waits for no preorder.
            if ($inquiry->status === InquiryStatus::AwaitingPayment) {
                $this->stock->letGoAll($inquiry, $by, 'The initial payment did not come in.');
                Preorder::query()->waiting()->whereRelation('inquiryItem.project', 'inquiry_id', $inquiry->id)->delete();
            }

            $this->holdOncePaid($inquiry, $before, $after, $by);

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

            if ($inquiry->conversation !== null) {
                $this->chats->postCard($inquiry->conversation, "Payment reminder, {$open->name()}", $open);
            }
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

        $this->holdOncePaid($inquiry, $before, $after, $by);

        // Nobody can pay the same request twice.
        if ($after->request?->id !== $payment->payment_request_id) {
            CloseCheckouts::dispatch($payment->payment_request_id)->afterCommit();
        }
    }

    /** The initial payment holds the order's stock, so no other client is promised the same slab. One a revision raised may start a preorder, or be all a released order waited for. */
    private function holdOncePaid(Inquiry $inquiry, PaymentLedger $before, PaymentLedger $after, ?User $by): void
    {
        if ($before->net() < $before->initial && $after->net() >= $after->initial && ! in_array($inquiry->status, [InquiryStatus::ForRefund, InquiryStatus::Cancelled], true)) {
            $this->stock->holdFor($inquiry, $by);
            $this->release->orderChanged($inquiry);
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
            ...PaymentLedger::LOAD, 'client.user', 'client.contacts', 'client.lead.owner', 'staff.user', 'projects', 'conversation', 'statusHistory',
        ])->findOrFail($inquiry->id);
    }

    /** Brings the inquiry's status in line with what was paid. The system does this, not a person. */
    public function settle(Inquiry $inquiry, ?PaymentStatus $before, bool $isCorrection = false): void
    {
        $ledger = PaymentLedger::of($inquiry);
        $hasInitial = $ledger->net() > 0 && $ledger->net() >= $ledger->initial;
        $isPaid = in_array($inquiry->status, [InquiryStatus::PartiallyPaid, InquiryStatus::FullyPaid], true);

        // They can still pay the quotation in force while a revision is worked on.
        $isWaiting = in_array($inquiry->status, [InquiryStatus::AwaitingPayment, ...InquiryStatus::beforeApproval()], true) && ! $inquiry->isHeldWork();

        $status = match (true) {
            $hasInitial && ($isWaiting || $isPaid) => $ledger->balance() === 0 ? InquiryStatus::FullyPaid : InquiryStatus::PartiallyPaid,
            // A revision can ask for a higher initial payment. The inquiry keeps its place until it is paid.
            $isPaid => $isCorrection ? InquiryStatus::AwaitingPayment : InquiryStatus::PartiallyPaid,
            // Past the order check, only the payment status changes.
            default => $inquiry->status,
        };

        $this->recordStatus($inquiry, $before);

        if ($status !== $inquiry->status) {
            $this->inquiries->changeStatus($inquiry, $status, null);
        }
    }

    /** Writes a change of the payment status to the audit log. The system works it out, so no person is named. */
    private function recordStatus(Inquiry $inquiry, ?PaymentStatus $before): void
    {
        $after = PaymentLedger::of($inquiry)->status();

        if ($after !== $before) {
            $this->audit->record(null, 'payment.status_changed', $inquiry, ['payment_status' => [$before, $after]]);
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
