<?php

use App\Enums\ContactType;
use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use App\Notifications\WorkNotice;
use App\Services\PaymentService;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use Database\Seeders\AccountingDemoSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Storage::fake('local'));

$pages = ['accounting.payments', 'accounting.refunds', 'accounting.inquiries'];

test('only Accounting opens its pages', function (string $page) {
    $this->get(route($page))->assertRedirect(route('login'));

    foreach ([Role::Marketing, Role::Sales, Role::Draftsman, Role::Owner] as $role) {
        $this->actingAs(staff($role))->get(route($page))->assertForbidden();
    }

    $this->actingAs(staff(Role::Accounting))->get(route($page))->assertOk();
})->with($pages);

test('Accounting has two-factor, and starts at the payments', function () {
    $carla = staff(Role::Accounting);
    $this->actingAs($carla)->get(route('dashboard'))->assertRedirect(route('accounting.payments'));

    $carla->forceFill(['two_factor_confirmed_at' => null])->save();
    $this->actingAs($carla)->get(route('accounting.payments'))->assertRedirect(route('security.edit'));
});

test('Accounting can do what the documentation lists', function () {
    $carla = staff(Role::Accounting);
    $can = array_values(array_filter(Permission::cases(), fn (Permission $permission): bool => $carla->can($permission->value)));

    expect($can)->toEqualCanonicalizing([
        Permission::PaymentsManage, Permission::ReportsView, Permission::CalendarView, Permission::ChatsSend, Permission::ChatsDirect,
    ]);
    $this->actingAs($carla)->get(route('owner.reports'))->assertOk();
    $this->get(route('owner.audit-log'))->assertForbidden();
});

test('Accounting reads an inquiry only once the client approved its quotation', function () {
    $paolo = staff(Role::Sales);
    $carla = staff(Role::Accounting);
    $inquiry = qualifiedFor($paolo);

    $this->actingAs($carla)->get(route('accounting.inquiries.show', $inquiry))->assertForbidden();
    acceptedFor($inquiry, $paolo);

    $this->get(route('accounting.inquiries.show', $inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('progress.payments.total', '₱39,782.40')
        ->where('progress.payments.due.can_send', true)
        ->where('progress.payments.due.step.name', 'Initial payment')
        ->where('inquiry.group_chat_id', null));
    $this->get(route('sales.inquiries.show', $inquiry))->assertForbidden();
});

test('the lists count and filter what has to be paid', function () {
    $this->travelTo(LocalTime::parse('2027-01-11', '10:00'));
    $paolo = staff(Role::Sales);
    $carla = staff(Role::Accounting);
    $payments = app(PaymentService::class);

    acceptedFor(qualifiedFor($paolo, 'Karen Dizon'), $paolo);
    $luis = qualifiedFor($paolo, 'Luis Ferrer');
    acceptedFor($luis, $paolo);
    paidBy($luis, $carla, method: PaymentMethod::Check);
    $leo = qualifiedFor($paolo, 'Leo Bautista');
    acceptedFor($leo, $paolo);
    paidBy($leo, $carla, 3_978_240);
    $tina = qualifiedFor($paolo, 'Tina Go');
    acceptedFor($tina, $paolo);
    paidBy($tina, $carla);
    $tina->refresh()->update(['status' => InquiryStatus::Completed]);
    $payments->request($tina, $carla);
    $alma = qualifiedFor($paolo, 'Alma Roque');
    acceptedFor($alma, $paolo);
    $payments->request($alma, $carla);
    $this->travel(9)->days();

    $names = fn (string $route, array $query, string $rows): array => array_column($this->actingAs($carla)->get(route($route, $query))->assertOk()->inertiaProps($rows), 'client');

    // What needs Accounting: a step to bill, or a bill that is late. An initial payment has no due date.
    expect($names('accounting.payments', [], 'rows'))->toEqualCanonicalizing(['Tina Go', 'Luis Ferrer', 'Karen Dizon'])
        ->and($names('accounting.payments', ['status' => 'to_bill'], 'rows'))->toEqualCanonicalizing(['Luis Ferrer', 'Karen Dizon'])
        ->and($names('accounting.payments', ['status' => 'awaiting'], 'rows'))->toEqualCanonicalizing(['Tina Go', 'Alma Roque'])
        ->and($names('accounting.payments', ['status' => 'overdue'], 'rows'))->toBe(['Tina Go'])
        ->and($names('accounting.payments', ['status' => 'partially_paid'], 'rows'))->toBe(['Luis Ferrer'])
        ->and($names('accounting.payments', ['status' => 'fully_paid'], 'rows'))->toBe(['Leo Bautista'])
        ->and($names('accounting.payments', ['status' => 'all', 'q' => 'bautista'], 'rows'))->toBe(['Leo Bautista'])
        // The open ones, as on every other inquiry list. Tina's is completed.
        ->and($names('accounting.inquiries', [], 'inquiries'))->toBe(['Alma Roque', 'Leo Bautista', 'Luis Ferrer', 'Karen Dizon'])
        ->and($names('accounting.inquiries', ['sort' => 'oldest'], 'inquiries'))->toBe(['Karen Dizon', 'Luis Ferrer', 'Leo Bautista', 'Alma Roque'])
        ->and($names('accounting.inquiries', ['status' => 'fully_paid'], 'inquiries'))->toBe(['Leo Bautista'])
        ->and($names('accounting.inquiries', ['status' => 'awaiting_payment'], 'inquiries'))->toBe(['Alma Roque'])
        ->and($names('accounting.inquiries', ['status' => 'quoted'], 'inquiries'))->toBe(['Alma Roque', 'Leo Bautista', 'Luis Ferrer', 'Karen Dizon'])
        ->and($names('accounting.inquiries', ['q' => 'ferrer'], 'inquiries'))->toBe(['Luis Ferrer'])
        ->and($names('accounting.inquiries', ['status' => 'completed'], 'inquiries'))->toBe(['Tina Go']);

    // Each row can be billed or recorded from the list, until nothing is left.
    $this->get(route('accounting.inquiries'))->assertInertia(fn (Assert $page) => $page
        ->where('inquiries.0.payment.due.can_send', false)
        ->where('inquiries.1.payment.due', null)
        ->where('inquiries.3.payment.due.can_send', true)
        ->where('inquiries.3.badges', [['label' => 'Quoted', 'tone' => 'violet']]));

    $this->get(route('accounting.payments', ['status' => 'overdue']))->assertInertia(fn (Assert $page) => $page
        ->where('staff.counts.payments', 3)
        ->where('rows.0.due.note', '2 days late')
        ->where('rows.0.status.label', 'Overdue')
        ->where('rows.0.due.step.name', 'After completion'));

    // The Owner's reports say the same.
    $this->actingAs(staff(Role::Owner))->get(route('owner.reports'))->assertInertia(fn (Assert $page) => $page
        ->where('collected.full', '₱79,564.80')
        ->where('collected.count', 3)
        ->where('collected.methods.0.label', 'Bank transfer')
        ->where('outstanding.full', '₱119,347.20')
        ->where('outstanding.count', 4)
        ->has('overdue.rows', 1)
        ->where('overdue.rows.0.client', 'Tina Go')
        ->where('overdue.total', '₱19,891.20'));
});

test('Accounting opens the papers of a payment, and other clients cannot', function () {
    $paolo = staff(Role::Sales);
    $carla = staff(Role::Accounting);
    $inquiry = qualifiedFor($paolo);
    acceptedFor($inquiry, $paolo);
    $payment = paidBy($inquiry, $carla);

    foreach ([$payment->receipt, $payment->request->billingFile] as $paper) {
        $file = PrivateFiles::present($paper)['url'];

        $this->actingAs($carla)->get($file)->assertOk();
        $this->actingAs($paolo)->get($file)->assertOk();
        $this->actingAs(User::factory()->create())->get($file)->assertForbidden();
        $this->actingAs(staff(Role::Sales))->get($file)->assertForbidden();
    }
});

test('an unpaid bill is reminded a day after it is sent, then once a week, and only once a day by hand', function () {
    $this->travelTo(LocalTime::parse('2027-01-11', '10:00'));
    $paolo = staff(Role::Sales);
    $carla = staff(Role::Accounting);
    $inquiry = qualifiedFor($paolo);
    acceptedFor($inquiry, $paolo);
    paidBy($inquiry, $carla);
    $inquiry->refresh()->update(['status' => InquiryStatus::Completed]);
    $request = app(PaymentService::class)->request($inquiry, $carla);
    $sent = fn (): int => $inquiry->client->user->notifications()->where('type', 'payment.reminder')->count();

    $this->artisan('payments:remind');
    expect($sent())->toBe(0);

    $this->travel(1)->days();
    $this->artisan('payments:remind');
    $this->artisan('payments:remind');
    expect($sent())->toBe(1)->and($paolo->notifications()->where('type', 'payment.overdue')->count())->toBe(0);

    $this->actingAs($carla)->post(route('accounting.payments.remind', $request));
    expect($sent())->toBe(1)
        ->and($inquiry->conversation->messages()->where('body', 'Payment reminder, After completion')->count())->toBe(1);

    $this->travel(7)->days();
    $this->artisan('payments:remind');
    expect($sent())->toBe(2)->and($paolo->notifications()->where('type', 'payment.overdue')->count())->toBe(1);
});

test('a client with no account is reminded at the email on their client record', function () {
    Notification::fake();
    $this->travelTo(LocalTime::parse('2027-01-11', '10:00'));
    $paolo = staff(Role::Sales);
    $inquiry = qualifiedFor($paolo, 'Ernesto Pineda', account: false);
    $inquiry->client->contacts()->create(['type' => ContactType::Email, 'value' => 'ernesto@example.com']);
    acceptedFor($inquiry, $paolo);
    app(PaymentService::class)->request($inquiry, staff(Role::Accounting));

    $this->travel(1)->days();
    $this->artisan('payments:remind');

    Notification::assertSentOnDemand(WorkNotice::class, fn (WorkNotice $notice, array $channels, object $notifiable): bool => $notice->kind === 'payment.reminder'
        && $notifiable->routes['mail'] === 'ernesto@example.com');
});

test('the demo data fills every Accounting page', function () {
    Http::preventStrayRequests();
    $this->seed();
    $this->seed(AccountingDemoSeeder::class);
    $carla = User::query()->where('email', 'accounting@example.com')->sole();
    $carla->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

    $this->actingAs($carla)->get(route('accounting.payments', ['status' => 'all']))->assertInertia(fn (Assert $page) => $page
        ->has('rows', fn (Assert $rows) => $rows->etc()));
    $this->get(route('accounting.refunds'))->assertInertia(fn (Assert $page) => $page->where('rows.0.client', 'Oscar Lim'));
    $this->get(route('accounting.refunds', ['status' => 'waiting']))->assertInertia(fn (Assert $page) => $page->has('rows', 1));
    $this->get(route('accounting.refunds', ['status' => 'paid']))->assertInertia(fn (Assert $page) => $page->has('rows', 1));

    // A second time adds nothing.
    $before = count($this->get(route('accounting.payments', ['status' => 'all']))->inertiaProps('rows'));
    $this->seed(AccountingDemoSeeder::class);
    $this->get(route('accounting.payments', ['status' => 'all']))->assertInertia(fn (Assert $page) => $page->has('rows', $before));
});

test('the inquiries list opens the group chat only for the Accounting user who joined it', function () {
    $paolo = staff(Role::Sales);
    $carla = staff(Role::Accounting);
    $inquiry = qualifiedFor($paolo);
    acceptedFor($inquiry, $paolo);
    $chat = fn ($user) => $this->actingAs($user)->get(route('accounting.inquiries'))->assertOk()->inertiaProps('inquiries.0.chat_id');

    expect($chat($carla))->toBeNull();
    paidBy($inquiry, $carla);

    expect($chat($carla))->toBe($inquiry->conversation->id)
        ->and($chat(staff(Role::Accounting)))->toBeNull();
});
