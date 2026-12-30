<?php

use App\Enums\CheckoutStatus;
use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\QuotationResponseDecision;
use App\Enums\RefundDecision;
use App\Enums\RefundType;
use App\Enums\Role;
use App\Exceptions\ActionBlocked;
use App\Models\Inquiry;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\RefundPayment;
use App\Notifications\WorkNotice;
use App\Services\PaymentService;
use App\Services\QuotationService;
use App\Services\RefundService;
use App\Support\LocalTime;
use App\Support\PaymentLedger;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    config(['services.paymongo.secret_key' => 'sk_test_key']);
    $this->rafael = staff(Role::Owner, 'Rafael Lim');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->carla = staff(Role::Accounting, 'Carla Mendoza');
    $this->inquiry = qualifiedFor($this->paolo);
    acceptedFor($this->inquiry, $this->paolo);
    $this->ledger = fn (): PaymentLedger => PaymentLedger::of(Inquiry::query()->with(PaymentLedger::LOAD)->findOrFail($this->inquiry->id));
    $this->ask = fn (string $amount, string $reason = 'The house is not built any more.') => $this->actingAs($this->paolo)
        ->post(route('sales.inquiries.status', $this->inquiry), ['action' => 'refund', 'amount' => $amount, 'reason' => $reason]);
    $this->decide = fn (array $data) => $this->actingAs($this->rafael)->post(route('owner.refunds.decide', Refund::query()->sole()), $data);
    $this->transfer = fn (array $data = []) => $this->actingAs($this->carla)->post(route('accounting.refunds.store', Refund::query()->latest('id')->first()), [
        'method' => 'bank_transfer', 'reference_number' => 'TRF-55', 'paid_on' => LocalTime::now()->format('Y-m-d'), 'proof' => UploadedFile::fake()->create('proof.pdf', 10, 'application/pdf'), ...$data,
    ]);
    // Money that came in through PayMongo.
    $this->online = function (int $amount = 1_989_120, string $id = 'pay_1'): Payment {
        $payment = paidBy($this->inquiry, $this->carla, $amount);
        $payment->update(['method' => PaymentMethod::GCash, 'reference_number' => $id]);
        $payment->checkout()->create(['checkout_session_id' => "cs_{$id}", 'status' => CheckoutStatus::Paid, 'expires_at' => now()]);

        return $payment;
    };
});

test('Sales asks for a refund, and the inquiry waits at For refund for the owner', function () {
    Notification::fake();
    paidBy($this->inquiry, $this->carla);
    $this->actingAs($this->paolo)->get(route('sales.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('sales.update.actions', fn ($actions): bool => collect($actions)->contains(fn (array $action): bool => $action['action'] === 'refund' && $action['amount']['paid'] === '₱19,891.20'))
        ->where('sales.payments.received', '₱19,891.20')
        ->where('sales.documents', fn ($groups): bool => collect($groups)->contains(fn (array $group): bool => $group['title'] === 'Payments' && count($group['files']) === 3)));
    ($this->ask)('15000')->assertSessionHasNoErrors();

    $refund = Refund::query()->sole();
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::ForRefund)
        ->and($refund->amount)->toBe('15000.00')
        ->and($refund->type)->toBe(RefundType::Cancellation)
        ->and($refund->decision)->toBeNull();
    Notification::assertSentTo($this->rafael, WorkNotice::class, fn (WorkNotice $notice, array $channels): bool => $notice->kind === 'refund.requested' && in_array('mail', $channels, true));

    $this->actingAs($this->rafael)->get(route('owner.approvals'))->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 1)
        ->where('waiting.0.kind', 'Refund')
        ->where('refund.total', '₱15,000.00')
        ->where('refund.paid', '₱19,891.20')
        ->where('refund.kept', '₱4,891.20')
        ->where('refund.back_to', 'Partially paid')
        ->where('staff.counts.approvals', 1));
    $this->get(route('owner.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('progress.review.button', 'Review refund')
        ->where('progress.next.title', 'A refund of ₱15,000.00 waits for your approval.')
        ->where('progress.next.mine', true));
    $this->actingAs($this->paolo)->get(route('sales.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('sales.next.title', 'Waiting for the owner to approve a refund of ₱15,000.00.'));
    $this->actingAs($this->carla)->get(route('accounting.inquiries.show', [$this->inquiry, 'tab' => 'payments']))->assertInertia(fn (Assert $page) => $page
        ->where('tab', 'payments')
        ->where('progress.review', null)
        ->where('progress.next.title', 'Waiting for the owner to approve a refund of ₱15,000.00.'));
});

test('a refund is never more than what the client paid, and needs a payment', function () {
    ($this->ask)('100');
    expect(Refund::query()->count())->toBe(0);

    paidBy($this->inquiry, $this->carla);
    ($this->ask)('19891.21');
    ($this->ask)('100', '')->assertSessionHasErrors('reason');
    expect(Refund::query()->count())->toBe(0)->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::PartiallyPaid);
});

test('only its sales person asks, and only the owner decides', function () {
    paidBy($this->inquiry, $this->carla);
    $this->actingAs(staff(Role::Sales))->post(route('sales.inquiries.status', $this->inquiry), ['action' => 'refund', 'amount' => '1', 'reason' => 'x'])->assertForbidden();
    ($this->ask)('15000');
    $refund = Refund::query()->sole();

    foreach ([$this->paolo, $this->carla] as $person) {
        $this->actingAs($person)->post(route('owner.refunds.decide', $refund), ['decision' => 'approved'])->assertForbidden();
    }
});

test('a declined refund needs a reason, and the work goes on where it was', function () {
    paidBy($this->inquiry, $this->carla);
    ($this->ask)('15000');
    ($this->decide)(['decision' => 'declined'])->assertSessionHasErrors('reason');
    ($this->decide)(['decision' => 'declined', 'reason' => 'The stone is already cut.'])->assertSessionHasNoErrors();

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PartiallyPaid)
        ->and(Refund::query()->sole()->decision)->toBe(RefundDecision::Declined);
    ($this->transfer)();
    expect(RefundPayment::query()->count())->toBe(0);
});

test('Accounting pays an approved refund by bank transfer, and the inquiry is cancelled', function () {
    paidBy($this->inquiry, $this->carla);
    ($this->ask)('15000');
    ($this->transfer)();
    expect(RefundPayment::query()->count())->toBe(0);

    ($this->decide)(['decision' => 'approved'])->assertSessionHasNoErrors();
    ($this->transfer)(['proof' => null])->assertSessionHasErrors('proof');
    ($this->transfer)()->assertSessionHasNoErrors();

    expect(RefundPayment::query()->sole()->amount)->toBe('15000.00')
        ->and(RefundPayment::query()->sole()->proof->original_name)->toBe('proof.pdf')
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::Cancelled)
        ->and(($this->ledger)()->status())->toBe(PaymentStatus::Refunded)
        ->and(($this->ledger)()->net())->toBe(489_120)
        ->and($this->paolo->notifications()->where('type', 'refund.paid')->count())->toBe(1);
});

test('a refund can be paid in cash, with the receipt the client signed as its proof, and only by Accounting', function () {
    paidBy($this->inquiry, $this->carla);
    ($this->ask)('15000');
    ($this->decide)(['decision' => 'approved']);

    $this->actingAs($this->paolo)->post(route('accounting.refunds.store', Refund::query()->sole()), [
        'method' => 'cash', 'reference_number' => 'OR-9', 'paid_on' => LocalTime::now()->format('Y-m-d'), 'proof' => UploadedFile::fake()->create('signed.pdf', 10, 'application/pdf'),
    ])->assertForbidden();
    ($this->transfer)(['method' => 'cash', 'proof' => null])->assertSessionHasErrors('proof');
    ($this->transfer)(['method' => 'cash', 'reference_number' => 'OR-9'])->assertSessionHasNoErrors();

    expect(RefundPayment::query()->sole()->method)->toBe(PaymentMethod::Cash)
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::Cancelled);
});

test('nothing to give back cancels the inquiry once the owner approves', function () {
    paidBy($this->inquiry, $this->carla);
    ($this->ask)('0')->assertSessionHasNoErrors();
    ($this->decide)(['decision' => 'approved']);

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Cancelled)->and(($this->ledger)()->status())->toBe(PaymentStatus::PartiallyPaid);
});

test('online money goes back through PayMongo, and counts when PayMongo has sent it', function () {
    ($this->online)();
    ($this->ask)('15000');
    ($this->decide)(['decision' => 'approved']);
    ($this->transfer)();
    expect(RefundPayment::query()->count())->toBe(0);

    Http::fake([
        '*/refunds' => Http::response(['data' => ['id' => 'ref_1', 'attributes' => ['status' => 'pending']]]),
        '*/refunds/ref_1' => Http::sequence()->push(['data' => ['id' => 'ref_1', 'attributes' => ['status' => 'processing']]])->push(['data' => ['id' => 'ref_1', 'attributes' => ['status' => 'succeeded']]]),
    ]);
    $refund = Refund::query()->sole();
    $this->actingAs($this->carla)->post(route('accounting.refunds.online', $refund))->assertSessionHasNoErrors();
    Http::assertSent(fn (Request $request): bool => $request['data']['attributes']['amount'] === 1_500_000 && $request['data']['attributes']['payment_id'] === 'pay_1');

    // Sending it twice does nothing.
    $this->post(route('accounting.refunds.online', $refund));
    expect(RefundPayment::query()->count())->toBe(1);

    app(RefundService::class)->checkSending();
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::ForRefund);
    app(RefundService::class)->checkSending();
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Cancelled)->and(RefundPayment::query()->sole()->paid_at)->not->toBeNull();
});

test('what PayMongo refuses is paid by bank transfer', function () {
    ($this->online)();
    ($this->ask)('15000');
    ($this->decide)(['decision' => 'approved']);
    Http::fake(['*/refunds' => Http::response(['errors' => [['detail' => 'The payment is too old.']]], 400)]);
    $this->actingAs($this->carla)->post(route('accounting.refunds.online', Refund::query()->sole()));

    $this->get(route('accounting.refunds'))->assertInertia(fn (Assert $page) => $page->where('rows.0.payout.online.0.refused', true)->where('rows.0.payout.by_hand', '₱15,000.00')->where('rows.0.can_pay', true));
    ($this->transfer)()->assertSessionHasNoErrors();

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Cancelled)->and(($this->ledger)()->refunded)->toBe(1_500_000);

    // Once it is paid it can still be viewed, but not paid again.
    $this->get(route('accounting.refunds', ['status' => 'paid']))->assertInertia(fn (Assert $page) => $page
        ->where('rows.0.can_pay', false)->where('rows.0.payout.left', '₱0.00')->where('rows.0.payout.by_hand', null));
});

test('a refund that got no answer is looked up before anything is sent again', function () {
    ($this->online)();
    ($this->ask)('15000');
    ($this->decide)(['decision' => 'approved']);
    $answers = [[], []];
    Http::fake([
        '*/refunds' => Http::response('', 500),
        '*/payments/pay_1' => function () use (&$answers) {
            $row = RefundPayment::query()->sole();
            $refunds = count($answers) === 2 ? [] : [['id' => 'ref_9', 'attributes' => ['status' => 'succeeded', 'notes' => "regray-refund-{$row->id}"]]];
            array_pop($answers);

            return Http::response(['data' => ['id' => 'pay_1', 'attributes' => ['refunds' => $refunds]]]);
        },
    ]);
    $this->actingAs($this->carla)->post(route('accounting.refunds.online', Refund::query()->sole()));
    expect(RefundPayment::query()->sole()->failed_at)->toBeNull();

    app(RefundService::class)->checkSending();
    expect(RefundPayment::query()->sole()->paid_at)->toBeNull();
    app(RefundService::class)->checkSending();
    expect(RefundPayment::query()->sole()->reference_number)->toBe('ref_9')->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::Cancelled);
});

test('money paid both ways goes back both ways', function () {
    ($this->online)();
    $this->inquiry->update(['status' => InquiryStatus::Completed]);
    paidBy($this->inquiry, $this->carla);
    $this->inquiry->update(['status' => InquiryStatus::FullyPaid]);
    ($this->ask)('30000');
    ($this->decide)(['decision' => 'approved']);

    $this->actingAs($this->carla)->get(route('accounting.refunds'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.0.payout.online_total', '₱19,891.20')
        ->where('rows.0.payout.by_hand', '₱10,108.80')
        ->where('rows.0.amount', '₱30,000.00'));
});

test('a lower revision gives back the difference once the client approves it, and the work goes on', function () {
    paidBy($this->inquiry, $this->carla, 3_978_240);
    $second = offeredFor($this->inquiry, $this->paolo, ['items' => lineAt($this->inquiry, '20000')]);

    // It waits for the client first.
    expect(Refund::query()->count())->toBe(0);
    $this->actingAs($this->carla)->get(route('accounting.refunds'))->assertInertia(fn (Assert $page) => $page->where('rows', []));
    $this->get(route('accounting.refunds', ['status' => 'waiting']))->assertInertia(fn (Assert $page) => $page
        ->where('rows.0.amount', '₱17,382.40')->where('rows.0.reason', 'Revision R2')->where('rows.0.payout', null)->where('rows.0.can_pay', false));

    app(QuotationService::class)->respond($second, $this->inquiry->client->user, QuotationResponseDecision::Approved);
    $refund = Refund::query()->sole();
    expect($refund->type)->toBe(RefundType::Revision)
        ->and($refund->amount)->toBe('17382.40')
        ->and($refund->decision)->toBe(RefundDecision::Approved)
        ->and($refund->decided_by)->toBe($this->rafael->id)
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::FullyPaid)
        // Another revision waits until it is paid.
        ->and(fn () => app(QuotationService::class)->open($this->inquiry, $this->paolo, 'Again'))->toThrow(ActionBlocked::class);

    ($this->transfer)()->assertSessionHasNoErrors();
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::FullyPaid)
        ->and(($this->ledger)()->status())->toBe(PaymentStatus::FullyPaid)
        ->and(($this->ledger)()->net())->toBe(2_240_000);
});

test('a revision that costs less than the balance only makes the balance smaller', function () {
    paidBy($this->inquiry, $this->carla);
    acceptedFor($this->inquiry, $this->paolo, ['items' => lineAt($this->inquiry, '20000')]);

    expect(Refund::query()->count())->toBe(0)->and(($this->ledger)()->balance())->toBe(250_880);
});

test('a check counts toward a refund once it is recorded', function () {
    paidBy($this->inquiry, $this->carla, method: PaymentMethod::Check);

    ($this->ask)('15000');
    expect(Refund::query()->sole()->amount)->toBe('15000.00');
});

test('asking for a refund takes back what the client was asked to pay', function () {
    paidBy($this->inquiry, $this->carla);
    acceptedFor($this->inquiry, $this->paolo, ['items' => lineAt($this->inquiry, '50000')]);
    $request = app(PaymentService::class)->request($this->inquiry, $this->carla);
    ($this->ask)('15000');

    expect($request->refresh()->cancelled_at)->not->toBeNull()->and(($this->ledger)()->due())->toBeNull();
});

test('a refund is not dated before it was approved, and Supply is told without the amount', function () {
    Notification::fake();
    $supply = staff(Role::SupplyOperations, 'Mario Cruz');
    paidBy($this->inquiry, $this->carla);
    ($this->ask)('15000');
    ($this->decide)(['decision' => 'approved'])->assertSessionHasNoErrors();

    Notification::assertSentTo($supply, WorkNotice::class, fn (WorkNotice $notice): bool => $notice->kind === 'refund.approved' && ! str_contains((string) json_encode($notice->toArray($supply)), '15,000'));
    ($this->transfer)(['paid_on' => LocalTime::now()->subDay()->format('Y-m-d')])->assertSessionHasErrors('paid_on');
    ($this->transfer)()->assertSessionHasNoErrors();
});
