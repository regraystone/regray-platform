<?php

namespace App\Services;

use App\Enums\CheckoutStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\ActionBlocked;
use App\Exceptions\PaymongoException;
use App\Jobs\CloseCheckouts;
use App\Jobs\HandlePaymongoEvent;
use App\Models\Payment;
use App\Models\PaymentCheckout;
use App\Models\PaymentRequest;
use App\Models\PaymongoWebhookEvent;
use App\Models\User;
use App\Support\Money;
use App\Support\PaymentLedger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Clients paying at PayMongo. The browser coming back from there proves
 * nothing: a payment counts only when PayMongo's signed message arrives, and
 * only for exactly what its page asked for.
 */
class OnlinePayments
{
    /** How long a payment page stays open. */
    private const int MINUTES = 60;

    /** By then a message from PayMongo has used up its own tries. */
    private const int MISSED_AFTER_HOURS = 2;

    public function __construct(
        private readonly PaymongoClient $paymongo,
        private readonly PaymentService $payments,
    ) {}

    /**
     * Opens a payment page for the client's request. Send them to the
     * checkout_url of its checkout.
     *
     * @param  int  $amount  What is due, or everything that is left, in centavos: PaymentLedger::payable().
     */
    public function start(PaymentRequest $request, User $client, PaymentMethod $method, int $amount, string $returnUrl, string $cancelUrl): Payment
    {
        $payment = DB::transaction(function () use ($request, $client, $method, $amount): Payment {
            $inquiry = $this->payments->locked($request->quotation->inquiry);
            $ledger = PaymentLedger::of($inquiry);

            if ($inquiry->client->user_id !== $client->id || $ledger->request?->is($request) !== true) {
                throw new ActionBlocked('This payment request is no longer open.');
            }

            if (! $method->isOnline() || ! in_array($amount, $ledger->payable(), true)) {
                throw new ActionBlocked('Pay '.implode(' or ', array_map(Money::signed(...), $ledger->payable())).'.');
            }

            if ($method === PaymentMethod::QrPh && $amount > PaymentMethod::QR_PH_MOST) {
                throw new ActionBlocked('QR Ph takes up to '.Money::signed(PaymentMethod::QR_PH_MOST).' for each payment. Choose another way to pay.');
            }

            $payment = $request->payments()->create(['method' => $method, 'amount' => Money::decimal($amount)]);
            $payment->checkout()->create(['status' => CheckoutStatus::Open, 'expires_at' => now()->addMinutes(self::MINUTES)]);
            // Only the newest page can be paid.
            CloseCheckouts::dispatch($request->id, $payment->id)->afterCommit();

            return $payment->setRelation('request', $request->setRelation('quotation', $ledger->quotation?->setRelation('inquiry', $inquiry)));
        });

        $checkout = $payment->checkout()->firstOrFail();
        $inquiry = $payment->request->quotation->inquiry;

        try {
            $session = $this->paymongo->createCheckout([
                'line_items' => [['name' => "{$request->name()}, {$inquiry->reference}", 'amount' => $amount, 'currency' => 'PHP', 'quantity' => 1]],
                'payment_method_types' => [$method->value],
                'success_url' => $returnUrl,
                'cancel_url' => $cancelUrl,
                'reference_number' => "{$inquiry->reference}-{$payment->id}",
                'description' => "Regray {$inquiry->reference}, {$inquiry->title()}",
                'send_email_receipt' => false,
                'show_description' => true,
                'show_line_items' => true,
                'metadata' => ['payment_id' => (string) $payment->id],
            ], "checkout-{$payment->id}");
        } catch (PaymongoException $exception) {
            report($exception);
            $checkout->update(['status' => CheckoutStatus::Failed]);

            throw new ActionBlocked('The payment page could not be opened. Please try again in a moment.');
        }

        $checkout->update(['checkout_session_id' => $session['id'], 'checkout_url' => data_get($session, 'attributes.checkout_url')]);

        return $payment->setRelation('checkout', $checkout);
    }

    /** PayMongo said this page was paid. Asks it for the details, then counts the payment once. */
    public function paid(PaymentCheckout $checkout): void
    {
        $session = $this->paymongo->checkout((string) $checkout->checkout_session_id);
        /** @var array<string, mixed>|null $paid */
        $paid = collect((array) data_get($session, 'attributes.payments', []))->first(fn (mixed $row): bool => data_get($row, 'attributes.status') === 'paid');

        if ($paid === null) {
            throw new PaymongoException('PayMongo has not finished this payment.');
        }

        if ((int) data_get($paid, 'attributes.amount') !== Money::centavos($checkout->payment->amount) || data_get($paid, 'attributes.currency') !== 'PHP') {
            Log::critical('PayMongo reports an amount that its page did not ask for.', ['payment_id' => $checkout->payment_id]);

            return;
        }

        DB::transaction(function () use ($checkout, $paid): void {
            $inquiry = $this->payments->locked($checkout->payment->request->quotation->inquiry);
            $payment = Payment::query()->with('checkout')->findOrFail($checkout->payment_id);

            if ($payment->confirmed_at !== null) {
                return;
            }

            $before = PaymentLedger::of($inquiry);
            $paidAt = data_get($paid, 'attributes.paid_at');
            $source = (array) data_get($paid, 'attributes.source', []);
            $isCard = $payment->method === PaymentMethod::Card;

            $payment->update([
                'reference_number' => (string) data_get($paid, 'id'),
                'received_at' => is_numeric($paidAt) ? CarbonImmutable::createFromTimestampUTC((int) $paidAt) : now(),
                'confirmed_at' => now(),
            ]);
            $payment->checkout?->update([
                'status' => CheckoutStatus::Paid,
                'card_brand' => $isCard && isset($source['brand']) ? mb_substr((string) $source['brand'], 0, 30) : null,
                'card_last4' => $isCard && isset($source['last4']) ? substr((string) $source['last4'], -4) : null,
            ]);

            if (Money::centavos($payment->amount) > $before->balance()) {
                Log::critical('A client paid online more than what was left.', ['payment_id' => $payment->id]);
            }

            $this->payments->confirmed($payment, $inquiry, $before, null);
        });
    }

    /**
     * Closes a page that can no longer be paid, so the client can start again.
     * One that is being paid right now stays, and PayMongo's message settles it.
     */
    public function close(PaymentCheckout $checkout): void
    {
        $id = $checkout->checkout_session_id;

        if ($id !== null && ! $this->paymongo->expireCheckout($id) && data_get($this->paymongo->checkout($id), 'attributes.status') !== 'expired') {
            return;
        }

        PaymentCheckout::query()->whereKey($checkout->id)->where('status', CheckoutStatus::Open)
            ->update(['status' => $id === null ? CheckoutStatus::Failed : CheckoutStatus::Expired]);
    }

    /**
     * Reads the messages again that failed after every try, until each is
     * handled: PayMongo does not repeat them, and a payment may be in one. Run
     * by the scheduler, at once and not on the queue, so none of them piles up.
     */
    public function readMissed(): int
    {
        $missed = PaymongoWebhookEvent::query()->whereNull('processed_at')
            ->where('created_at', '<=', now()->subHours(self::MISSED_AFTER_HOURS))->orderBy('id')->pluck('id');

        foreach ($missed as $id) {
            rescue(fn () => Bus::dispatchNow(new HandlePaymongoEvent($id)));
        }

        return $missed->count();
    }

    /** Run by the scheduler. Returns how many pages were past their time. */
    public function closeOld(): int
    {
        $old = PaymentCheckout::query()->where('status', CheckoutStatus::Open)->where('expires_at', '<=', now())->get();

        foreach ($old as $checkout) {
            rescue(fn () => $this->close($checkout));
        }

        return $old->count();
    }
}
