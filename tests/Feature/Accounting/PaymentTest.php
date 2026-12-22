<?php

use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRequestType;
use App\Enums\PaymentStatus;
use App\Enums\QuotationResponseDecision;
use App\Enums\Role;
use App\Exceptions\ActionBlocked;
use App\Models\Inquiry;
use App\Models\Payment;
use App\Models\PaymentRequest;
use App\Notifications\WorkNotice;
use App\Services\InquiryService;
use App\Services\PaymentService;
use App\Services\QuotationService;
use App\Support\LocalTime;
use App\Support\PaymentLedger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->rafael = staff(Role::Owner, 'Rafael Lim');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->carla = staff(Role::Accounting, 'Carla Mendoza');
    $this->inquiry = qualifiedFor($this->paolo);
    $this->payments = app(PaymentService::class);
    $this->ledger = fn (): PaymentLedger => PaymentLedger::of(Inquiry::query()->with(PaymentLedger::LOAD)->findOrFail($this->inquiry->id));
    $this->receipt = fn (): UploadedFile => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf');
    $this->record = fn (array $data) => $this->actingAs($this->carla)->post(route('accounting.payments.store', ($this->ledger)()->request), [
        'method' => 'cash', 'amount' => '19891.20', 'reference_number' => 'OR-1001', 'received_on' => LocalTime::now()->format('Y-m-d'), 'receipt' => ($this->receipt)(), ...$data,
    ]);
});

test('nothing is due before the client approves, and then the initial payment of the terms', function () {
    expect(($this->ledger)()->due())->toBeNull()->and(($this->ledger)()->status())->toBeNull();

    acceptedFor($this->inquiry, $this->paolo);

    expect(($this->ledger)()->due())->toBe(['type' => PaymentRequestType::Initial, 'amount' => 1_989_120])
        ->and(($this->ledger)()->status())->toBe(PaymentStatus::Awaiting)
        ->and($this->inquiry->status)->toBe(InquiryStatus::AwaitingPayment)
        ->and($this->carla->notifications()->where('type', 'quotation.client_approved')->count())->toBe(1);
});

test('a payment request goes to the client once, with a billing statement by email', function () {
    Notification::fake();
    acceptedFor($this->inquiry, $this->paolo);

    $this->actingAs($this->carla)->post(route('accounting.payments.ask', $this->inquiry))->assertSessionHasNoErrors();
    $this->post(route('accounting.payments.ask', $this->inquiry));

    $request = PaymentRequest::query()->sole();
    $client = $this->inquiry->client->user;

    expect($request->amount)->toBe('19891.20')
        ->and($request->type)->toBe(PaymentRequestType::Initial)
        ->and($request->billingFile->original_name)->toBe("{$this->inquiry->reference} Billing statement, initial payment.pdf")
        ->and(Storage::disk('local')->get($request->billingFile->path))->toStartWith('%PDF')
        ->and($this->inquiry->conversation->messages()->where('type', 'card')->latest('id')->first()->body)->toBe('Payment request, Initial payment');

    Notification::assertSentTo($client, WorkNotice::class, function (WorkNotice $notice, array $channels) use ($client, $request): bool {
        return $notice->kind === 'payment.requested' && in_array('mail', $channels, true)
            && $notice->fileId === $request->billing_file_id && count($notice->toMail($client)->rawAttachments) === 1;
    });
});

test('a client who did not verify their email gets no email', function () {
    Notification::fake();
    acceptedFor($this->inquiry, $this->paolo);
    $this->inquiry->client->user->forceFill(['email_verified_at' => null])->save();
    $this->payments->request($this->inquiry, $this->carla);

    Notification::assertSentTo($this->inquiry->client->user->refresh(), WorkNotice::class, fn (WorkNotice $notice, array $channels): bool => $notice->kind === 'payment.requested' && ! in_array('mail', $channels, true));
});

test('the initial payment moves the inquiry to Partially paid, and the full amount to Fully paid', function (string $amount, InquiryStatus $status, PaymentStatus $payment) {
    acceptedFor($this->inquiry, $this->paolo);
    $this->payments->request($this->inquiry, $this->carla);

    ($this->record)(['amount' => $amount])->assertSessionHasNoErrors();

    expect($this->inquiry->refresh()->status)->toBe($status)
        ->and(($this->ledger)()->status())->toBe($payment)
        ->and(($this->ledger)()->request)->toBeNull()
        ->and(($this->ledger)()->due())->toBeNull()
        ->and($this->paolo->notifications()->where('type', 'payment.confirmed')->count())->toBe(1);
})->with([
    'initial' => ['19891.20', InquiryStatus::PartiallyPaid, PaymentStatus::PartiallyPaid],
    'full' => ['39782.40', InquiryStatus::FullyPaid, PaymentStatus::FullyPaid],
]);

test('a client pays exactly the initial payment or everything', function (string $amount) {
    acceptedFor($this->inquiry, $this->paolo);
    $this->payments->request($this->inquiry, $this->carla);

    ($this->record)(['amount' => $amount]);

    expect(Payment::query()->count())->toBe(0)->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::AwaitingPayment);
})->with(['10000', '19891.19', '39782.41']);

test('cash and transfers need a receipt, a number and a day that has come', function () {
    acceptedFor($this->inquiry, $this->paolo);
    $this->payments->request($this->inquiry, $this->carla);

    ($this->record)(['receipt' => null, 'reference_number' => '', 'received_on' => LocalTime::now()->addDay()->format('Y-m-d')])
        ->assertSessionHasErrors(['receipt', 'reference_number', 'received_on']);
    ($this->record)(['method' => 'gcash'])->assertSessionHasErrors('method');

    expect(Payment::query()->count())->toBe(0);
});

test('a check counts only once it clears', function () {
    acceptedFor($this->inquiry, $this->paolo);
    $this->payments->request($this->inquiry, $this->carla);

    ($this->record)(['method' => 'check', 'receipt' => null])->assertSessionHasNoErrors();
    $check = Payment::query()->sole();

    expect($check->confirmed_at)->toBeNull()
        ->and(($this->ledger)()->status())->toBe(PaymentStatus::Awaiting)
        ->and(($this->ledger)()->clearing->id)->toBe($check->id)
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::AwaitingPayment);

    // Nothing else is paid, and Sales cannot cancel, while the bank clears it.
    ($this->record)([]);
    expect(Payment::query()->count())->toBe(1)
        ->and(fn () => app(InquiryService::class)->cancelUnpaid($this->inquiry, $this->paolo, 'Changed their mind'))->toThrow(ActionBlocked::class);

    $clear = fn (array $data) => $this->post(route('accounting.payments.clear', $check), ['cleared_on' => LocalTime::now()->format('Y-m-d'), ...$data]);
    $clear([])->assertSessionHasErrors('receipt');
    $clear(['receipt' => ($this->receipt)()])->assertSessionHasNoErrors();

    expect($check->refresh()->confirmed_at)->not->toBeNull()
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::PartiallyPaid);
});

test('a correction is a new entry, and the wrong one stays', function () {
    acceptedFor($this->inquiry, $this->paolo);
    $payment = paidBy($this->inquiry, $this->carla);

    $this->actingAs($this->carla)->post(route('accounting.payments.correct', $payment), [
        'amount' => '15000', 'reference_number' => 'TRF-88214', 'received_on' => LocalTime::now()->format('Y-m-d'), 'reason' => 'Typed the wrong amount.',
    ])->assertSessionHasNoErrors();

    $correction = Payment::query()->where('corrects_payment_id', $payment->id)->sole();

    expect($payment->refresh()->amount)->toBe('19891.20')
        ->and($correction->amount)->toBe('15000.00')
        ->and(($this->ledger)()->received)->toBe(1_500_000)
        ->and(($this->ledger)()->status())->toBe(PaymentStatus::PartiallyPaid)
        // The initial payment is short again, so the rest of it is due.
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::AwaitingPayment)
        ->and(($this->ledger)()->due()['amount'])->toBe(489_120)
        ->and(fn () => $this->payments->correct($payment, $this->carla, ['amount' => 0, 'reference_number' => 'x', 'received_on' => LocalTime::now()->format('Y-m-d'), 'reason' => 'Again']))->toThrow(ActionBlocked::class);

    paidBy($this->inquiry, $this->carla, 489_120);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PartiallyPaid)->and(($this->ledger)()->received)->toBe(1_989_120);
});

test('a check that bounced is corrected to nothing, and the request is open again', function () {
    acceptedFor($this->inquiry, $this->paolo);
    $check = paidBy($this->inquiry, $this->carla, method: PaymentMethod::Check);

    $this->payments->correct($check, $this->carla, ['amount' => 0, 'reference_number' => 'CHK-1', 'received_on' => LocalTime::now()->format('Y-m-d'), 'reason' => 'It bounced.']);

    expect(($this->ledger)()->clearing)->toBeNull()
        ->and(($this->ledger)()->received)->toBe(0)
        ->and(($this->ledger)()->payable())->toBe([1_989_120, 3_978_240]);

    paidBy($this->inquiry, $this->carla);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PartiallyPaid);
});

test('the balance is asked for once the work is completed, and changes only the payment status', function () {
    acceptedFor($this->inquiry, $this->paolo);
    paidBy($this->inquiry, $this->carla);
    expect(fn () => $this->payments->request($this->inquiry, $this->carla))->toThrow(ActionBlocked::class);

    app(InquiryService::class)->changeStatus($this->inquiry, InquiryStatus::Completed, null);
    expect($this->carla->notifications()->where('type', 'inquiry.completed')->count())->toBe(1);
    $request = $this->payments->request($this->inquiry, $this->carla);

    expect($request->type)->toBe(PaymentRequestType::Balance)
        ->and($request->amount)->toBe('19891.20')
        ->and($request->dueOn()->format('Y-m-d'))->toBe(LocalTime::now()->addDays(7)->format('Y-m-d'));
    $this->actingAs($this->carla)->get(route('accounting.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('progress.next.text', 'The balance of ₱19,891.20 is still to be paid.')
        ->where('progress.steps.4.when', LocalTime::shortDay(now())));

    paidBy($this->inquiry, $this->carla);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Completed)
        ->and(($this->ledger)()->status())->toBe(PaymentStatus::FullyPaid);
});

test('a higher revision asks for the added initial payment, and the inquiry keeps its status', function () {
    acceptedFor($this->inquiry, $this->paolo);
    paidBy($this->inquiry, $this->carla);

    // Waiting for the client, the old one stays in force.
    $second = offeredFor($this->inquiry, $this->paolo, ['items' => lineAt($this->inquiry, '50000')]);
    expect(($this->ledger)()->total)->toBe(3_978_240)->and($this->inquiry->status)->toBe(InquiryStatus::PartiallyPaid);

    app(QuotationService::class)->respond($second, $this->inquiry->client->user, QuotationResponseDecision::Approved);

    expect(($this->ledger)()->total)->toBe(5_600_000)
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::PartiallyPaid)
        ->and(($this->ledger)()->due())->toBe(['type' => PaymentRequestType::AddedInitial, 'amount' => 810_880]);

    paidBy($this->inquiry, $this->carla);
    expect(($this->ledger)()->due())->toBeNull()->and(($this->ledger)()->received)->toBe(2_800_000);
});

test('a higher revision of a fully paid inquiry leaves the rest as the balance', function () {
    acceptedFor($this->inquiry, $this->paolo);
    paidBy($this->inquiry, $this->carla, 3_978_240);
    acceptedFor($this->inquiry, $this->paolo, ['items' => lineAt($this->inquiry, '50000')]);

    expect(($this->ledger)()->status())->toBe(PaymentStatus::PartiallyPaid)
        ->and($this->inquiry->status)->toBe(InquiryStatus::PartiallyPaid)
        ->and(($this->ledger)()->due())->toBeNull()
        ->and(($this->ledger)()->balance())->toBe(1_621_760);
});

test('a new revision takes back what was asked for the old one', function () {
    acceptedFor($this->inquiry, $this->paolo);
    $request = $this->payments->request($this->inquiry, $this->carla);
    acceptedFor($this->inquiry, $this->paolo, ['items' => lineAt($this->inquiry, '50000')]);

    expect($request->refresh()->cancelled_at)->not->toBeNull()
        ->and($this->inquiry->status)->toBe(InquiryStatus::AwaitingPayment)
        ->and(($this->ledger)()->due())->toBe(['type' => PaymentRequestType::Initial, 'amount' => 2_800_000]);
});

test('paying during a revision moves the inquiry on, and the revision goes on beside it', function () {
    acceptedFor($this->inquiry, $this->paolo);
    $this->payments->request($this->inquiry, $this->carla);
    offeredFor($this->inquiry, $this->paolo, ['items' => lineAt($this->inquiry, '50000')]);
    expect($this->inquiry->status)->toBe(InquiryStatus::Quoted);

    paidBy($this->inquiry, $this->carla);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PartiallyPaid);

    app(QuotationService::class)->respond($this->inquiry->latestQuotation(), $this->inquiry->client->user, QuotationResponseDecision::Declined, 'Keep the first one.');
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PartiallyPaid)->and(($this->ledger)()->total)->toBe(3_978_240);
});

test('cancelling before paying takes back the request, and is blocked once money is in', function () {
    acceptedFor($this->inquiry, $this->paolo);
    $request = $this->payments->request($this->inquiry, $this->carla);
    app(InquiryService::class)->cancelUnpaid($this->inquiry, $this->paolo, 'They chose another supplier.');

    expect($request->refresh()->cancelled_at)->not->toBeNull()
        ->and(($this->ledger)()->due())->toBeNull()
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::Cancelled);
});

test('the history keeps every payment, with the balance after each', function () {
    acceptedFor($this->inquiry, $this->paolo);
    $payment = paidBy($this->inquiry, $this->carla);
    $this->payments->correct($payment, $this->carla, ['amount' => 3_978_240, 'reference_number' => 'TRF-88213', 'received_on' => LocalTime::now()->format('Y-m-d'), 'reason' => 'They paid all of it.']);

    $history = $this->actingAs($this->carla)->get(route('accounting.inquiries.show', $this->inquiry))->assertOk()->inertiaProps('history');
    $titles = collect($history)->pluck('detail', 'title');

    expect($titles)->toMatchArray([
        'Initial payment requested' => '₱19,891.20',
        'Payment confirmed' => '₱19,891.20 by Bank transfer. Balance ₱19,891.20',
        'Payment corrected' => '₱19,891.20 to ₱39,782.40. Balance ₱0.00',
        'Payment status is fully paid' => 'From partially paid',
    ]);
});

test('the BIR invoice is attached to a payment later', function () {
    acceptedFor($this->inquiry, $this->paolo);
    $payment = paidBy($this->inquiry, $this->carla);

    $this->actingAs($this->carla)->post(route('accounting.payments.attach', $payment), ['kind' => 'invoice', 'file' => ($this->receipt)()])->assertSessionHasNoErrors();

    expect($payment->refresh()->invoice->original_name)->toBe('receipt.pdf');
});
