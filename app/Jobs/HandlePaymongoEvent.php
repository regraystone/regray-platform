<?php

namespace App\Jobs;

use App\Models\PaymentCheckout;
use App\Models\PaymongoWebhookEvent;
use App\Services\OnlinePayments;
use App\Services\RefundService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Acts on one signed message from PayMongo, and tries again later when PayMongo cannot be reached. */
class HandlePaymongoEvent implements ShouldQueue
{
    use Queueable;

    public const string PAID = 'checkout_session.payment.paid';

    /** What PayMongo is asked to tell. A failed payment changes nothing here: the request stays open. */
    public const array TYPES = [self::PAID, 'payment.refunded', 'payment.refund.updated'];

    public int $tries = 6;

    /** @var list<int> */
    public array $backoff = [10, 30, 120, 600, 3600];

    public function __construct(public readonly int $eventId) {}

    public function handle(OnlinePayments $online, RefundService $refunds): void
    {
        $event = PaymongoWebhookEvent::query()->findOrFail($this->eventId);

        if ($event->processed_at !== null) {
            return;
        }

        if ($event->type === self::PAID) {
            $checkout = PaymentCheckout::query()
                ->where('checkout_session_id', data_get($event->payload, 'data.attributes.data.id'))
                ->with('payment.request.quotation.inquiry')
                ->first();

            if ($checkout !== null) {
                $online->paid($checkout);
            }
        } else {
            $refunds->checkSending();
        }

        $event->update(['processed_at' => now()]);
    }
}
