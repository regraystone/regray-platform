<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Enums\QuotationState;
use App\Enums\RefundDecision;
use App\Enums\RefundType;
use App\Exceptions\ActionBlocked;
use App\Exceptions\PaymongoException;
use App\Models\Inquiry;
use App\Models\Quotation;
use App\Models\Refund;
use App\Models\RefundPayment;
use App\Models\User;
use App\Support\Money;
use App\Support\PaymentLedger;
use App\Support\RefundPlan;
use App\Support\StockLevels;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Money that goes back to a client: Sales asks for it, the owner decides and
 * Accounting pays it. Nothing is paid before the owner approves.
 */
class RefundService
{
    /** After this many minutes, a refund that PayMongo does not know of was never made. */
    private const int LOST_AFTER = 10;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly WorkNotifier $notifier,
        private readonly InquiryService $inquiries,
        private readonly PaymentService $payments,
        private readonly OpenRequests $openRequests,
        private readonly PrivateFiles $files,
        private readonly PaymongoClient $paymongo,
    ) {}

    /**
     * Sales cancels an inquiry the client has paid for. It waits at For refund
     * until the owner decides.
     *
     * @param  int  $amount  In centavos. Zero when nothing goes back.
     */
    public function request(Inquiry $inquiry, User $by, int $amount, string $reason): Refund
    {
        return DB::transaction(function () use ($inquiry, $by, $amount, $reason): Refund {
            $inquiry = $this->payments->locked($inquiry);
            $inquiry->loadMissing('quotations.approval');
            $ledger = PaymentLedger::of($inquiry);

            if (($why = self::blockedBecause($inquiry, $ledger)) !== null) {
                throw new ActionBlocked($why);
            }

            if ($amount < 0 || $amount > $ledger->refundable() || $ledger->quotation === null) {
                throw new ActionBlocked('The client can get back up to '.Money::signed($ledger->refundable()).'.');
            }

            $refund = $ledger->quotation->refunds()->create([
                'type' => RefundType::Cancellation,
                'amount' => Money::decimal($amount),
                'reason' => $reason,
                'requested_by' => $by->id,
            ]);
            $this->openRequests->cancel($inquiry, $by);
            $this->audit->record($by, 'refund.requested', $inquiry, ['amount' => [null, $refund->amount]], $reason);
            $this->inquiries->changeStatus($inquiry, InquiryStatus::ForRefund, $by, $reason);
            $this->notifier->refundRequested($refund->setRelation('quotation', $ledger->quotation->setRelation('inquiry', $inquiry)), $by);

            return $refund;
        });
    }

    /** Why Sales cannot ask for a refund now. Null when they can. */
    public static function blockedBecause(Inquiry $inquiry, PaymentLedger $ledger): ?string
    {
        return match (true) {
            $inquiry->status === InquiryStatus::ForRefund => 'A refund was already requested for this inquiry.',
            $inquiry->status === InquiryStatus::Completed => 'This inquiry is completed, so it can no longer be cancelled.',
            $ledger->refundable() <= 0 => 'The client has not paid anything that can go back.',
            $inquiry->latestQuotation()?->state() === QuotationState::Waiting => "{$inquiry->latestQuotation()->name()} is waiting for the owner. Withdraw it first.",
            default => null,
        };
    }

    /** The owner's decision, or their backup's. Declined, the inquiry goes back to the status it had. */
    public function decide(Refund $refund, User $by, RefundDecision $decision, ?string $reason = null): void
    {
        DB::transaction(function () use ($refund, $by, $decision, $reason): void {
            [$inquiry, $refund] = $this->locked($refund);

            if ($refund->decision !== null) {
                throw new ActionBlocked('This refund was already decided.');
            }

            if ($decision === RefundDecision::Declined && blank($reason)) {
                throw new ActionBlocked('Give the reason for declining it.');
            }

            $refund->update(['decision' => $decision, 'decision_reason' => $reason, 'decided_by' => $by->id, 'decided_at' => now()]);
            $this->audit->record($by, "refund.{$decision->value}", $inquiry, ['amount' => [null, $refund->amount]], $reason);

            if ($decision === RefundDecision::Declined && $inquiry->status === InquiryStatus::ForRefund) {
                $this->inquiries->changeStatus($inquiry, $inquiry->statusBefore(InquiryStatus::ForRefund), $by, $reason);
            }

            $this->notifier->refundDecided($refund, $by, $decision, $reason);
            $this->finish($refund, $inquiry, PaymentLedger::of($inquiry));
        });
    }

    /**
     * The client approved a revision that costs less than they paid. The owner
     * approved the difference together with the revision. The work goes on.
     */
    public function quotationAccepted(Inquiry $inquiry, Quotation $quotation): void
    {
        $inquiry->load(PaymentLedger::LOAD);
        $ledger = PaymentLedger::of($inquiry);
        $amount = $ledger->excessOver($ledger->total);

        if ($amount === 0) {
            return;
        }

        $refund = $quotation->refunds()->create([
            'type' => RefundType::Revision,
            'amount' => Money::decimal($amount),
            'reason' => $quotation->revision_reason,
            'requested_by' => $quotation->created_by,
            'decision' => RefundDecision::Approved,
            'decided_by' => $quotation->approval?->decided_by,
            'decided_at' => $quotation->approval?->decided_at,
        ]);
        $inquiry->unsetRelation('refunds');
        $this->audit->record(null, 'refund.approved', $inquiry, ['amount' => [null, $refund->amount]], "{$quotation->name()} costs less than what was paid.");
        $this->notifier->refundReady($refund->setRelation('quotation', $quotation->setRelation('inquiry', $inquiry)));
    }

    /**
     * Sends back through PayMongo what was paid online. Returns what PayMongo
     * said when it refused any of it.
     */
    public function sendOnline(Refund $refund, User $by): ?string
    {
        // Written down before PayMongo is asked, so nothing is ever sent twice.
        $rows = DB::transaction(function () use ($refund, $by): array {
            [$inquiry, $refund] = $this->locked($refund);
            $parts = RefundPlan::of($refund, PaymentLedger::of($inquiry))->online;

            if ($parts === []) {
                throw new ActionBlocked('There is nothing to send back through PayMongo.');
            }

            return array_map(fn (array $part): RefundPayment => $refund->payments()->create([
                'payment_id' => $part['payment']->id,
                'method' => $part['payment']->method,
                'amount' => Money::decimal($part['amount']),
                'paid_by' => $by->id,
            ]), $parts);
        });

        $refused = null;

        foreach ($rows as $row) {
            try {
                $this->settle($row, $this->paymongo->createRefund((string) $row->payment->reference_number, Money::centavos($row->amount), self::note($row), self::note($row)));
            } catch (PaymongoException $exception) {
                report($exception);

                // Without an answer it may still have gone through. The scheduler finds out.
                if ($exception->isRefusal()) {
                    $row->update(['failed_at' => now()]);
                    $refused = $exception->getMessage();
                }
            }
        }

        return $refused;
    }

    /**
     * Records what Accounting sent back by bank transfer or check.
     *
     * @param  array{method: PaymentMethod, reference_number: string, paid_on: string, proof: UploadedFile}  $data
     */
    public function recordPaid(Refund $refund, User $by, array $data): void
    {
        DB::transaction(function () use ($refund, $by, $data): void {
            [$inquiry, $refund] = $this->locked($refund);
            $before = PaymentLedger::of($inquiry);
            $parts = RefundPlan::of($refund, $before)->byHand();

            if ($parts === []) {
                throw new ActionBlocked('There is nothing to pay back by bank transfer or check.');
            }

            $proof = $this->files->store($data['proof'], 'refunds', $by);

            foreach ($parts as $part) {
                $refund->payments()->create([
                    'payment_id' => $part['payment']->id,
                    'method' => $data['method'],
                    'amount' => Money::decimal($part['amount']),
                    'reference_number' => $data['reference_number'],
                    'paid_by' => $by->id,
                    'paid_at' => PaymentService::moment($data['paid_on']),
                    'proof_file_id' => $proof->id,
                ]);
            }

            $this->audit->record($by, 'file.added', $inquiry, ['file' => [null, $proof->original_name]]);
            $this->paid($refund, $inquiry, $before, $by, RefundPlan::sum($parts), $data['method'], $data['reference_number']);
        });
    }

    /** Asks PayMongo about every refund it is still sending. Run by the scheduler and by its messages. */
    public function checkSending(): int
    {
        $rows = RefundPayment::query()->whereNull('paid_at')->whereNull('failed_at')->with(['payment', 'refund.quotation.inquiry'])->get();

        foreach ($rows as $row) {
            rescue(function () use ($row): void {
                $data = $row->reference_number === null ? $this->look($row) : $this->paymongo->refund($row->reference_number);

                if ($data !== null) {
                    $this->settle($row, $data);
                } elseif ($row->created_at->lte(now()->subMinutes(self::LOST_AFTER))) {
                    $row->update(['failed_at' => now()]);
                }
            });
        }

        return $rows->count();
    }

    /**
     * A refund that got no answer when it was sent, if PayMongo made it.
     *
     * @return array<string, mixed>|null
     */
    private function look(RefundPayment $row): ?array
    {
        $refunds = data_get($this->paymongo->payment((string) $row->payment->reference_number), 'attributes.refunds');

        if (! is_array($refunds)) {
            throw new PaymongoException("PayMongo did not list the refunds of payment {$row->payment_id}.");
        }

        return collect($refunds)->first(fn (mixed $refund): bool => data_get($refund, 'attributes.notes') === self::note($row));
    }

    /**
     * Writes down where PayMongo is with a refund.
     *
     * @param  array<string, mixed>  $data
     */
    private function settle(RefundPayment $row, array $data): void
    {
        DB::transaction(function () use ($row, $data): void {
            [$inquiry, $refund] = $this->locked($row->refund);
            $before = PaymentLedger::of($inquiry);
            $row = $refund->payments->firstOrFail('id', $row->id);

            if ($row->paid_at !== null) {
                return;
            }

            $row->update(['reference_number' => (string) data_get($data, 'id')]);
            $status = data_get($data, 'attributes.status');

            if ($status === 'failed') {
                $row->update(['failed_at' => now()]);
                $this->notifier->refundFailed($refund, $row);
            } elseif ($status === 'succeeded') {
                $row->update(['paid_at' => now(), 'failed_at' => null]);
                $this->paid($refund, $inquiry, $before, null, Money::centavos($row->amount), $row->method, $row->reference_number);
            }
        });
    }

    private function paid(Refund $refund, Inquiry $inquiry, PaymentLedger $before, ?User $by, int $amount, PaymentMethod $method, ?string $reference): void
    {
        $refund->unsetRelation('payments');
        $inquiry->unsetRelation('refunds')->load(PaymentLedger::LOAD);
        $after = PaymentLedger::of($inquiry);

        $this->audit->record($by, 'refund.paid', $inquiry, [
            'amount' => [null, Money::decimal($amount)],
            'method' => [null, $method],
            'reference_number' => [null, $reference],
            'received_total' => [Money::decimal($before->net()), Money::decimal($after->net())],
        ]);
        $this->finish($refund, $inquiry, $before);
    }

    /** Once all of it is with the client, they and Sales hear it, and a cancelled inquiry closes. */
    private function finish(Refund $refund, Inquiry $inquiry, PaymentLedger $before): void
    {
        if (! $refund->isPaid()) {
            return;
        }

        $inquiry->load(PaymentLedger::LOAD);
        $this->payments->settle($inquiry, $before->status());

        if (Money::centavos($refund->amount) > 0) {
            $this->notifier->refundPaid($refund, $inquiry);
        }

        if ($refund->type === RefundType::Cancellation && $inquiry->status === InquiryStatus::ForRefund) {
            // Supply Operations first decides what comes back from the projects.
            if (StockLevels::hasReleased($inquiry)) {
                $this->notifier->returnsToCheck($inquiry);

                return;
            }

            $this->inquiries->changeStatus($inquiry, InquiryStatus::Cancelled, null, $refund->reason);
            $this->notifier->inquiryCancelled($inquiry, null);
        }
    }

    /**
     * The refund as it is now, with its inquiry held until the transaction ends.
     *
     * @return array{Inquiry, Refund}
     */
    private function locked(Refund $refund): array
    {
        $inquiry = $this->payments->locked($refund->quotation->inquiry);
        $refund = $inquiry->refunds->firstOrFail('id', $refund->id);
        $refund->setRelation('quotation', $inquiry->quotations->firstOrFail('id', $refund->quotation_id)->setRelation('inquiry', $inquiry));

        return [$inquiry, $refund];
    }

    /** Names a refund at PayMongo, so it can be found again. */
    private static function note(RefundPayment $row): string
    {
        return "regray-refund-{$row->id}";
    }
}
