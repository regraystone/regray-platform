<?php

namespace App\Services;

use App\Jobs\CloseCheckouts;
use App\Models\Inquiry;
use App\Models\User;
use App\Support\PaymentLedger;

/** Takes back what a client was asked to pay, once it no longer holds. */
class OpenRequests
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Call it inside the transaction that holds the inquiry. */
    public function cancel(Inquiry $inquiry, ?User $by): void
    {
        $inquiry->load(PaymentLedger::LOAD);
        $request = PaymentLedger::of($inquiry)->request;

        if ($request === null) {
            return;
        }

        $request->update(['cancelled_at' => now()]);
        $inquiry->unsetRelation('paymentRequests');
        $this->audit->record($by, 'payment.request_cancelled', $inquiry, ['type' => [$request->type, null], 'amount' => [$request->amount, null]]);
        CloseCheckouts::dispatch($request->id)->afterCommit();
    }
}
