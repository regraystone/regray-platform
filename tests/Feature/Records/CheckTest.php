<?php

use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Inquiry;
use App\Models\OrderVerification;
use App\Models\User;
use App\Services\QuotationService;
use Database\Seeders\RecordsDemoSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->carla = staff(Role::Accounting, 'Carla Mendoza');
    $this->tess = staff(Role::RecordsCoordinator, 'Tess Aquino');
    $this->inquiry = withAddress(qualifiedFor($this->paolo, 'Marco Reyes'));
    $this->all = ['quotation', 'approval', 'payments', 'client', 'files', 'preorders'];
});

$pages = ['records.checks', 'records.approvals', 'records.inquiries'];

test('only the Records Coordinator opens their pages', function (string $page) {
    $this->get(route($page))->assertRedirect(route('login'));

    foreach ([Role::Marketing, Role::Sales, Role::Draftsman, Role::Owner, Role::Accounting] as $role) {
        $this->actingAs(staff($role))->get(route($page))->assertForbidden();
    }

    $this->actingAs($this->tess)->get(route($page))->assertOk();
})->with($pages);

test('the Records Coordinator starts at the order checks and can do what the documentation lists', function () {
    $this->actingAs($this->tess)->get(route('dashboard'))->assertRedirect(route('records.checks'));
    $can = array_values(array_filter(Permission::cases(), fn (Permission $permission): bool => $this->tess->can($permission->value)));

    expect($can)->toEqualCanonicalizing([
        Permission::OrdersVerify, Permission::ApprovalsRecord, Permission::CalendarView, Permission::ChatsSend, Permission::ChatsDirect,
    ]);
});

test('an order reaches the Records Coordinator once its initial payment is in', function () {
    acceptedFor($this->inquiry, $this->paolo);

    $this->actingAs($this->tess)->get(route('records.inquiries.show', $this->inquiry))->assertForbidden();
    $this->get(route('records.checks'))->assertInertia(fn (Assert $page) => $page->where('check', null)->where('waiting', []));

    paidBy($this->inquiry, $this->carla)->update(['invoice_file_id' => null]);
    $notice = $this->tess->notifications()->sole();

    expect($notice->data['title'])->toBe("{$this->inquiry->reference} is ready for its order check")
        ->and($notice->data['url'])->toBe(route('records.checks.show', $this->inquiry, absolute: false));

    $this->get(route('records.checks'))->assertInertia(fn (Assert $page) => $page
        ->component('records/check')
        ->has('waiting', 1)
        ->where('waiting.0.url', route('records.checks.show', $this->inquiry, absolute: false))
        ->where('waiting.0.heading', $this->inquiry->reference)
        ->where('waiting.0.who', 'Marco Reyes')
        ->where('waiting.0.amount', '₱39,782.40')
        ->where('check.reference', $this->inquiry->reference)
        ->where('check.status.label', 'Partially paid')
        ->has('check.checks', 6)
        ->where('check.checks.0.detail', 'R1, 1 project, total ₱39,782.40')
        ->where('check.checks.1.detail', fn (string $detail) => str_starts_with($detail, 'Marco Reyes approved R1 on '))
        ->where('check.checks.2.detail', '50% of the total is ₱19,891.20. Received ₱19,891.20 in 1 payment')
        ->where('check.checks.2.warning', '1 payment has no BIR invoice yet.')
        ->where('check.checks.3.warning', null)
        ->where('check.checks.4.warning', null)
        ->where('check.checks.5.detail', 'No preorder items')
        ->where('check.money.balance', '₱19,891.20')
        ->where('check.blocker', null)
        ->where('check.verified', null)
        ->where('staff.counts.checks', 1)
        ->where('staff.counts.answers', 0));
});

test('approving needs every line ticked, and moves the order to For job order with its note', function () {
    acceptedFor($this->inquiry, $this->paolo);
    paidBy($this->inquiry, $this->carla);
    $note = 'Deliveries only from 9 PM. Ask for the gate pass two days before.';

    $this->actingAs($this->tess)->post(route('records.checks.store', $this->inquiry), ['checks' => ['quotation'], 'note' => $note])
        ->assertSessionHasErrors(['checks' => 'Tick every line of the checklist first.']);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PartiallyPaid);

    $this->post(route('records.checks.store', $this->inquiry), ['checks' => $this->all, 'note' => $note])
        ->assertRedirect(route('records.checks'));

    $check = OrderVerification::query()->sole();
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::ForJobOrder)
        ->and($check->note)->toBe($note)
        ->and($check->verified_by)->toBe($this->tess->id)
        ->and(AuditLog::query()->where('event', 'order.verified')->sole()->role)->toBe('records_coordinator')
        // Whoever approves joins the group chat.
        ->and($this->inquiry->conversation->members()->where('user_id', $this->tess->id)->exists())->toBeTrue()
        ->and($this->inquiry->conversation->messages()->where('body', 'Tess Aquino (Records) joined the chat.')->count())->toBe(1);

    // Done once.
    $this->post(route('records.checks.store', $this->inquiry), ['checks' => $this->all]);
    expect(OrderVerification::query()->count())->toBe(1);

    $this->get(route('records.checks.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('check.verified.by', 'Tess Aquino')
        ->where('check.verified.note', $note)
        ->where('check.waiting', null)
        ->where('waiting', []));
    $this->get(route('records.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('check.note', $note)
        ->where('progress.steps.5.who', 'Tess Aquino, Records Coordinator')
        ->where('progress.steps.5.state', 'done')
        ->where('progress.steps.6.state', 'current'));

    // Sales reads that it was checked, but not the note.
    $this->actingAs($this->paolo)->get(route('sales.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('history', fn ($history) => collect($history)->contains(fn ($entry) => $entry['title'] === 'Order checked' && $entry['by'] === 'Tess Aquino, Records Coordinator')
            && ! str_contains(json_encode($page->toArray()['props']), 'gate pass')));
});

test('an order cannot be approved while a revision is decided or more initial payment is due', function () {
    acceptedFor($this->inquiry, $this->paolo);
    paidBy($this->inquiry, $this->carla);
    $quotations = app(QuotationService::class);
    $revision = $quotations->open($this->inquiry->refresh(), $this->paolo, 'A measurement was wrong.');
    $quotations->save($revision, $this->paolo, pricingOf($this->inquiry, ['items' => lineAt($this->inquiry, '20000')]));
    $quotations->submit($revision, $this->paolo);

    $this->actingAs($this->tess)->get(route('records.checks.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('check.blocker', 'Revision R2 is being decided. Check the order once the client approves it.'));
    $this->post(route('records.checks.store', $this->inquiry), ['checks' => $this->all])
        ->assertInertiaFlash('toast.message', 'Revision R2 is being decided. Check the order once the client approves it.');
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PartiallyPaid);
});

test('the inquiries list has the shared columns, and offers a check only on an order that waits', function () {
    acceptedFor($this->inquiry, $this->paolo);
    $unpaid = $this->inquiry->reference;
    $paid = withAddress(qualifiedFor($this->paolo, 'Dana Robles'));
    acceptedFor($paid, $this->paolo);
    paidBy($paid, $this->carla);
    $list = fn (array $query = []) => $this->actingAs($this->tess)->get(route('records.inquiries', $query));

    $list()->assertInertia(fn (Assert $page) => $page
        ->has('inquiries', 1)
        ->where('inquiries.0.reference', $paid->reference)
        ->where('inquiries.0.client', 'Dana Robles')
        ->has('inquiries.0.badges')
        ->has('inquiries.0.due')
        ->where('inquiries.0.waiting', true));
    $list(['q' => $unpaid])->assertInertia(fn (Assert $page) => $page->has('inquiries', 0));
    $list(['status' => 'waiting'])->assertInertia(fn (Assert $page) => $page->has('inquiries', 1)->where('filters.status', 'waiting'));
    $list(['status' => 'checked'])->assertInertia(fn (Assert $page) => $page->has('inquiries', 0));
    $list(['status' => 'fully_paid'])->assertInertia(fn (Assert $page) => $page->has('inquiries', 0));

    $this->post(route('records.checks.store', $paid), ['checks' => $this->all]);

    $list(['status' => 'waiting'])->assertInertia(fn (Assert $page) => $page->has('inquiries', 0));
    $list(['status' => 'checked'])->assertInertia(fn (Assert $page) => $page->has('inquiries', 1)->where('inquiries.0.waiting', false));
    $list(['status' => 'partially_paid'])->assertInertia(fn (Assert $page) => $page->has('inquiries', 1));
});

test('the inquiry page opens the group chat only for whoever approved the order', function () {
    acceptedFor($this->inquiry, $this->paolo);
    paidBy($this->inquiry, $this->carla);
    $chat = fn ($user) => $this->actingAs($user)->get(route('records.inquiries.show', $this->inquiry))->assertOk()->inertiaProps('inquiry.group_chat_id');

    expect($chat($this->tess))->toBeNull();
    $this->post(route('records.checks.store', $this->inquiry), ['checks' => $this->all]);

    expect($chat($this->tess))->toBe($this->inquiry->conversation->id)
        ->and($chat(staff(Role::RecordsCoordinator)))->toBeNull();
});

test('an order that waits a day reminds the Records Coordinator once', function () {
    acceptedFor($this->inquiry, $this->paolo);
    paidBy($this->inquiry, $this->carla);
    $sent = fn (): int => $this->tess->notifications()->where('type', 'reminder.order_check')->count();

    $this->artisan('work:remind');
    expect($sent())->toBe(0);

    $this->travel(25)->hours();
    $this->artisan('work:remind');
    $this->artisan('work:remind');
    expect($sent())->toBe(1);
});

test('the demo data fills every Records Coordinator page', function () {
    Http::preventStrayRequests();
    $this->seed();
    $this->seed(RecordsDemoSeeder::class);
    $tess = User::query()->where('email', 'records@example.com')->sole();

    $this->actingAs($tess)->get(route('records.checks'))->assertInertia(fn (Assert $page) => $page
        ->where('waiting.0.heading', fn (string $reference) => $page->toArray()['props']['check']['reference'] === $reference)
        ->where('check.blocker', null));
    $this->get(route('records.approvals'))->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 2)
        ->where('waiting', fn ($cards) => collect($cards)->contains(fn ($card) => str_starts_with($card['who'], 'Nora Castro')))
        ->where('recorded', fn ($rows) => collect($rows)->contains('client', 'Fe Ramos')));
    $this->get(route('records.inquiries', ['status' => 'checked']))->assertInertia(fn (Assert $page) => $page
        ->where('inquiries', fn ($rows) => count($rows) > 0));

    // Every order moved past its check has one.
    expect(Inquiry::query()->whereNotIn('status', [...InquiryStatus::paidAndWaiting(), InquiryStatus::Cancelled, InquiryStatus::ForRefund])
        ->whereHas('statusHistory', fn ($row) => $row->whereIn('status', InquiryStatus::paidAndWaiting()))
        ->whereDoesntHave('orderVerification')->count())->toBe(0);

    // A second time adds nothing.
    $this->seed(RecordsDemoSeeder::class);
    $this->get(route('records.approvals'))->assertInertia(fn (Assert $page) => $page->has('waiting', 2));
});
