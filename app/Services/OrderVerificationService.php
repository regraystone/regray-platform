<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Enums\QuotationState;
use App\Exceptions\ActionBlocked;
use App\Models\Inquiry;
use App\Models\OrderVerification;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\PaymentLedger;
use Illuminate\Support\Facades\DB;

/**
 * The Records Coordinator's check of a paid order. They only check: they
 * cannot return the order or change it. Approving moves the inquiry to For
 * job order, and its note is for operations alone.
 */
class OrderVerificationService
{
    /** The checklist of docs/system-documentation.md, which the Records Coordinator ticks. */
    public const array CHECKS = ['quotation', 'approval', 'payments', 'client', 'files', 'preorders'];

    public const array LOAD = [...PaymentLedger::LOAD, 'orderVerification.verifiedBy'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly InquiryService $inquiries,
        private readonly ConversationService $chats,
        private readonly WorkNotifier $notifier,
    ) {}

    /** Why the order cannot be approved now, or null when it can. Needs LOAD. */
    public static function blocker(Inquiry $inquiry): ?string
    {
        if ($inquiry->orderVerification !== null) {
            $check = $inquiry->orderVerification;

            return "{$inquiry->reference} was checked by {$check->verifiedBy->name} on ".LocalTime::shortDay($check->verified_at).'.';
        }

        if (! in_array($inquiry->status, InquiryStatus::paidAndWaiting(), true)) {
            return "{$inquiry->reference} is at {$inquiry->status->label()}, so its order cannot be checked now.";
        }

        $ledger = PaymentLedger::of($inquiry);
        $latest = $inquiry->latestQuotation();

        // A paid inquiry keeps its status while a revision is decided.
        if ($latest !== null && $latest->isNot($ledger->quotation) && in_array($latest->state(), [QuotationState::Waiting, QuotationState::WithClient, QuotationState::ChangesAsked, QuotationState::Draft, QuotationState::Returned], true)) {
            return "Revision {$latest->name()} is being decided. Check the order once the client approves it.";
        }

        if ($ledger->net() < $ledger->initial) {
            return 'Accounting has to confirm '.Money::signed($ledger->initial - $ledger->net()).' more of the initial payment first.';
        }

        return null;
    }

    public function approve(Inquiry $inquiry, User $by, ?string $note): void
    {
        DB::transaction(function () use ($inquiry, $by, $note): void {
            $inquiry = Inquiry::query()->lockForUpdate()
                ->with([...self::LOAD, 'client.user', 'projects', 'staff.user', 'conversation', 'statusHistory'])
                ->findOrFail($inquiry->id);

            $blocker = self::blocker($inquiry);

            if ($blocker !== null) {
                throw new ActionBlocked($blocker);
            }

            $note = trim((string) $note) === '' ? null : trim((string) $note);

            $inquiry->orderVerification()->save(new OrderVerification([
                'verified_by' => $by->id,
                'verified_at' => now(),
                'note' => $note,
            ]));
            // The note goes into the log, which Sales and Accounting read without it.
            $this->audit->record($by, 'order.verified', $inquiry, ['note' => [null, $note]]);
            $this->inquiries->changeStatus($inquiry, InquiryStatus::ForJobOrder, $by);
            // Whoever approves the order check joins the group chat.
            $this->chats->join($inquiry->conversation, $by, 'Records');
            $this->notifier->orderVerified($inquiry, $by, $note);
        });
    }
}
