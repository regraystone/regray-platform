<?php

use App\Enums\CheckoutStatus;
use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Exceptions\ActionBlocked;
use App\Models\Inquiry;
use App\Models\Payment;
use App\Models\PaymentCheckout;
use App\Models\PaymongoWebhookEvent;
use App\Services\OnlinePayments;
use App\Services\PaymentService;
use App\Support\PaymentLedger;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** A checkout page as PayMongo describes it, paid when an amount is given. */
function sessionOf(string $id, ?int $paid = null, string $status = 'active', array $source = []): array
{
    return ['data' => ['id' => $id, 'attributes' => [
        'checkout_url' => "https://checkout.paymongo.com/{$id}",
        'status' => $status,
        'payments' => $paid === null ? [] : [['id' => 'pay_1', 'attributes' => [
            'amount' => $paid, 'currency' => 'PHP', 'status' => 'paid', 'paid_at' => now()->getTimestamp(), 'source' => $source,
        ]]],
    ]]];
}

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    config(['services.paymongo.secret_key' => 'sk_test_key', 'services.paymongo.webhook_secret' => 'whsk_secret']);
    staff(Role::Owner);
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->carla = staff(Role::Accounting, 'Carla Mendoza');
    $this->inquiry = qualifiedFor($this->paolo);
    acceptedFor($this->inquiry, $this->paolo);
    $this->request = app(PaymentService::class)->request($this->inquiry, $this->carla);
    $this->client = $this->inquiry->client->user;
    $this->ledger = fn (): PaymentLedger => PaymentLedger::of(Inquiry::query()->with(PaymentLedger::LOAD)->findOrFail($this->inquiry->id));
    $this->start = fn (PaymentMethod $method = PaymentMethod::GCash, int $amount = 1_989_120): Payment => app(OnlinePayments::class)
        ->start($this->request->fresh(), $this->client, $method, $amount, 'https://regray.test/back', 'https://regray.test/cancel');
    // What PayMongo sends, signed as it does.
    $this->tell = function (string $session, string $event = 'evt_1', string $type = 'checkout_session.payment.paid', ?string $secret = 'whsk_secret', bool $live = false) {
        $body = (string) json_encode(['data' => ['id' => $event, 'attributes' => ['type' => $type, 'livemode' => $live, 'data' => ['id' => $session]]]]);
        $time = (string) now()->getTimestamp();
        $signature = hash_hmac('sha256', "{$time}.{$body}", (string) $secret);

        return $this->call('POST', route('webhooks.paymongo'), server: ['CONTENT_TYPE' => 'application/json', 'HTTP_PAYMONGO_SIGNATURE' => "t={$time},te={$signature},li="], content: $body);
    };
});

test('a client gets a payment page for what is due or for everything', function () {
    Http::fake(['*/checkout_sessions' => Http::response(sessionOf('cs_1'))]);

    $payment = ($this->start)(PaymentMethod::GCash, 3_978_240);

    expect($payment->checkout->checkout_url)->toBe('https://checkout.paymongo.com/cs_1')
        ->and($payment->confirmed_at)->toBeNull()
        ->and(($this->ledger)()->received)->toBe(0);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Idempotency-Key', "checkout-{$payment->id}")
        && $request['data']['attributes']['line_items'][0]['amount'] === 3_978_240
        && $request['data']['attributes']['payment_method_types'] === ['gcash']);

    expect(fn () => ($this->start)(PaymentMethod::GCash, 1_000_000))->toThrow(ActionBlocked::class);
});

test('only the client of the inquiry can pay it', function () {
    expect(fn () => app(OnlinePayments::class)->start($this->request, leadOf()->client->user, PaymentMethod::Card, 1_989_120, 'a', 'b'))->toThrow(ActionBlocked::class);
});

test('QR Ph takes up to 50,000 pesos', function () {
    acceptedFor($this->inquiry, $this->paolo, ['items' => lineAt($this->inquiry, '100000')]);
    $this->request = app(PaymentService::class)->request($this->inquiry, $this->carla);

    expect(fn () => ($this->start)(PaymentMethod::QrPh, 5_600_000))->toThrow(ActionBlocked::class, 'QR Ph takes up to ₱50,000.00');
});

test('coming back from PayMongo proves nothing, and its signed message does', function () {
    Http::fake([
        '*/checkout_sessions' => Http::response(sessionOf('cs_1')),
        '*/checkout_sessions/cs_1' => Http::response(sessionOf('cs_1', 1_989_120, source: ['type' => 'card', 'brand' => 'visa', 'last4' => '4242'])),
    ]);
    $payment = ($this->start)(PaymentMethod::Card);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::AwaitingPayment);

    ($this->tell)('cs_1')->assertOk();

    expect($payment->refresh()->confirmed_at)->not->toBeNull()
        ->and($payment->reference_number)->toBe('pay_1')
        ->and($payment->howPaid())->toBe('Visa ending 4242')
        ->and($payment->checkout->status)->toBe(CheckoutStatus::Paid)
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::PartiallyPaid);

    // PayMongo repeats its messages, and may send another about the same page.
    ($this->tell)('cs_1')->assertOk();
    ($this->tell)('cs_1', 'evt_2')->assertOk();
    expect(($this->ledger)()->received)->toBe(1_989_120)->and(PaymongoWebhookEvent::query()->count())->toBe(2);
});

test('a message with a wrong signature is refused', function () {
    ($this->tell)('cs_1', secret: 'someone else')->assertForbidden();
    $this->postJson(route('webhooks.paymongo'), [])->assertForbidden();
    config(['services.paymongo.webhook_secret' => null]);
    ($this->tell)('cs_1')->assertNotFound();

    expect(PaymongoWebhookEvent::query()->count())->toBe(0);
});

test('a live message is ignored while the test key is in use', function () {
    ($this->tell)('cs_1', live: true)->assertOk();

    expect(PaymongoWebhookEvent::query()->count())->toBe(0);
});

test('a payment of another amount is not counted', function () {
    Http::fake([
        '*/checkout_sessions' => Http::response(sessionOf('cs_1')),
        '*/checkout_sessions/cs_1' => Http::response(sessionOf('cs_1', 100)),
    ]);
    $payment = ($this->start)();
    ($this->tell)('cs_1')->assertOk();

    expect($payment->refresh()->confirmed_at)->toBeNull()->and(($this->ledger)()->received)->toBe(0);
});

test('a message that failed after every try is read again until the payment is recorded', function () {
    $isDown = true;
    Http::fake(['*' => function (Request $request) use (&$isDown) {
        return match (true) {
            $request->method() === 'POST' && str_ends_with($request->url(), '/checkout_sessions') => Http::response(sessionOf('cs_1')),
            $isDown => Http::response([], 500),
            default => Http::response(sessionOf('cs_1', 1_989_120)),
        };
    }]);
    $payment = ($this->start)();
    $event = PaymongoWebhookEvent::query()->create(['event_id' => 'evt_1', 'type' => 'checkout_session.payment.paid', 'payload' => ['data' => ['attributes' => ['data' => ['id' => 'cs_1']]]]]);

    // Its own tries come first, and a message is never given up for its age.
    expect(app(OnlinePayments::class)->readMissed())->toBe(0);
    $this->travel(8)->days();
    $this->artisan('payments:close')->assertSuccessful();
    expect($event->refresh()->processed_at)->toBeNull();

    $isDown = false;
    $this->artisan('payments:close')->assertSuccessful();
    expect($event->refresh()->processed_at)->not->toBeNull()
        ->and($payment->refresh()->confirmed_at)->not->toBeNull()
        ->and(($this->ledger)()->received)->toBe(1_989_120)
        ->and(app(OnlinePayments::class)->readMissed())->toBe(0);
});

test('an expired page leaves the request open', function () {
    Http::fake([
        '*/checkout_sessions' => Http::response(sessionOf('cs_1')),
        '*/checkout_sessions/cs_1/expire' => Http::response(sessionOf('cs_1', status: 'expired')),
    ]);
    ($this->start)();
    $this->travel(61)->minutes();
    $this->artisan('payments:close')->assertSuccessful();

    expect(PaymentCheckout::query()->sole()->status)->toBe(CheckoutStatus::Expired)
        ->and(($this->ledger)()->onlineExpired())->toBeTrue()
        ->and(($this->ledger)()->request->id)->toBe($this->request->id);
});

test('paying in person closes the page that was open', function () {
    Http::fake([
        '*/checkout_sessions' => Http::response(sessionOf('cs_1')),
        '*/checkout_sessions/cs_1/expire' => Http::response(sessionOf('cs_1', status: 'expired')),
    ]);
    ($this->start)();
    paidBy($this->inquiry, $this->carla);

    expect(PaymentCheckout::query()->sole()->status)->toBe(CheckoutStatus::Expired);
});

test('a page that could not be opened is not left waiting', function () {
    Http::fake(['*/checkout_sessions' => Http::response(['errors' => [['detail' => 'The key is wrong.']]], 401)]);

    expect(fn () => ($this->start)())->toThrow(ActionBlocked::class, 'could not be opened')
        ->and(PaymentCheckout::query()->sole()->status)->toBe(CheckoutStatus::Failed);
});

test('the webhook is made with one command', function () {
    Http::fake(['*/webhooks' => Http::response(['data' => ['id' => 'hook_1', 'attributes' => ['secret_key' => 'whsk_new']]])]);

    $this->artisan('paymongo:webhook', ['url' => 'https://regray.test/webhooks/paymongo'])->expectsOutputToContain('PAYMONGO_WEBHOOK_SECRET=whsk_new')->assertSuccessful();
    $this->artisan('paymongo:webhook', ['url' => 'http://localhost'])->assertFailed();
});
