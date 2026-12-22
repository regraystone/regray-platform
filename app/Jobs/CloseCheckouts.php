<?php

namespace App\Jobs;

use App\Enums\CheckoutStatus;
use App\Models\PaymentCheckout;
use App\Services\OnlinePayments;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;

/** Closes the payment pages of a request that was paid, cancelled or started again. */
class CloseCheckouts implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 30, 120, 600];

    public function __construct(public readonly int $requestId, public readonly ?int $exceptPaymentId = null) {}

    public function handle(OnlinePayments $online): void
    {
        PaymentCheckout::query()
            ->where('status', CheckoutStatus::Open)
            ->whereHas('payment', fn (Builder $payment) => $payment
                ->where('payment_request_id', $this->requestId)
                ->when($this->exceptPaymentId !== null, fn (Builder $query) => $query->where('id', '<', $this->exceptPaymentId)))
            ->get()
            ->each(fn (PaymentCheckout $checkout) => $online->close($checkout));
    }
}
