<?php

namespace App\Services;

use App\Enums\PaymentRequestType;
use App\Exceptions\ActionBlocked;
use App\Models\PaymentRequest;
use App\Queries\AccountingWork;
use App\Support\PaymentLedger;

/**
 * Reminds clients who were asked to pay and have not: of an initial payment
 * after a day, and of a balance once it is overdue. After that, once a week.
 */
class PaymentReminder
{
    private const int EVERY_DAYS = 7;

    public function __construct(private readonly AccountingWork $work, private readonly PaymentService $payments) {}

    /** Run by the scheduler. Returns how many clients were reminded. */
    public function send(): int
    {
        $sent = 0;

        foreach ($this->work->open() as ['ledger' => $ledger]) {
            $request = $ledger->request;

            if ($request === null || ! self::isTime($request, $ledger)) {
                continue;
            }

            try {
                $this->payments->remind($request, null);
                $sent++;
            } catch (ActionBlocked) {
                // Paid or reminded since the list was read.
            }
        }

        return $sent;
    }

    private static function isTime(PaymentRequest $request, PaymentLedger $ledger): bool
    {
        // The money is on its way.
        if ($ledger->clearing !== null) {
            return false;
        }

        // Sales cancels an inquiry whose quotation expired before it was paid.
        if ($request->type === PaymentRequestType::Initial && $ledger->quotation?->isPastValidity()) {
            return false;
        }

        if ($request->reminded_at !== null) {
            // An hour short of a week, so a daily run never skips one.
            return $request->reminded_at->lte(now()->subDays(self::EVERY_DAYS)->addHour());
        }

        return $request->type === PaymentRequestType::Balance ? $request->daysLate() > 0 : $request->created_at->lte(now()->subDay());
    }
}
