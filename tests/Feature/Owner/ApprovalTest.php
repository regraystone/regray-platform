<?php

use App\Enums\InquiryStatus;
use App\Enums\QuotationDecision;
use App\Enums\QuotationResponseDecision;
use App\Enums\QuotationState;
use App\Enums\Role;
use App\Models\ApprovalBackup;
use App\Models\AuditLog;
use App\Models\Quotation;
use App\Notifications\WorkNotice;
use App\Services\ApprovalBackups;
use App\Services\PrivateFiles;
use App\Services\QuotationService;
use App\Services\WaitingWorkReminder;
use App\Support\LocalTime;
use Database\Seeders\QuotationTermSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    (new QuotationTermSeeder)->run();
    $this->rafael = staff(Role::Owner, 'Rafael Lim');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->inquiry = qualifiedFor($this->paolo);
    $this->quotations = app(QuotationService::class);
    $this->answer = fn (Quotation $quotation, array $data) => $this->post(route('owner.approvals.decide', $quotation), ['version' => $quotation->refresh()->submitted_at->getTimestamp(), ...$data]);
    // The Administrator names the backup, on their Approvals page.
    $this->nameBackup = fn ($person, int $from = 0, int $to = 3) => app(ApprovalBackups::class)
        ->name($this->rafael, $person, LocalTime::now()->addDays($from), LocalTime::now()->addDays($to));
});

test('the Owner lands on the approvals, and the one that waited longest is open', function () {
    $this->travel(-3)->hours();
    $first = submittedFor($this->inquiry, $this->paolo);
    $this->travelBack();
    submittedFor(qualifiedFor($this->paolo, 'Dana Robles'), $this->paolo);

    $this->actingAs($this->rafael)->get(route('dashboard'))->assertRedirect(route('owner.approvals'));
    $this->get(route('owner.approvals'))->assertInertia(fn (Assert $page) => $page
        ->component('owner/approvals')
        ->has('waiting', 2)
        ->where('waiting.0.waiting', '3 hours')
        ->where('quotation.id', $first->id)
        ->where('quotation.before', null)
        ->where('quotation.items.0.project', 'Staircase')
        ->where('quotation.items.0.amount', '₱35,520.00')
        ->where('quotation.total', '₱39,782.40')
        ->where('quotation.initial.label', 'Initial payment, 50%')
        ->where('quotation.initial.amount', '₱19,891.20')
        ->where('staff.counts.approvals', 2));
});

test('approving sends the quotation to the client and moves the inquiry to Quoted', function () {
    $quotation = submittedFor($this->inquiry, $this->paolo);

    $this->actingAs($this->rafael);
    ($this->answer)($quotation, ['decision' => 'approved', 'reason' => 'Not sent anywhere'])->assertRedirect(route('owner.approvals'));

    expect($quotation->refresh()->load('approval')->isApprovedByOwner())->toBeTrue()
        ->and($quotation->approval->reason)->toBeNull()
        ->and($quotation->approval->decided_by)->toBe($this->rafael->id)
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::Quoted);
    $this->get(route('owner.approvals'))->assertInertia(fn (Assert $page) => $page->has('waiting', 0)->where('quotation', null));
    // An old link leads to its inquiry.
    $this->get(route('owner.approvals.show', $quotation))->assertRedirect(route('owner.inquiries.show', $this->inquiry));
});

test('returning needs a reason, and Sales gets it', function () {
    Notification::fake();
    $quotation = submittedFor($this->inquiry, $this->paolo);

    $this->actingAs($this->rafael);
    ($this->answer)($quotation, ['decision' => 'returned', 'reason' => ''])->assertSessionHasErrors('reason');
    ($this->answer)($quotation, ['decision' => 'returned', 'reason' => 'The delivery is missing.'])->assertSessionHasNoErrors();

    expect($this->inquiry->refresh()->latestQuotation()->state())->toBe(QuotationState::Returned);
    Notification::assertSentTo($this->paolo, fn (WorkNotice $notice): bool => $notice->kind === 'quotation.returned');
});

test('a version that Sales sent again after the page opened is not approved unseen', function () {
    $quotation = submittedFor($this->inquiry, $this->paolo);
    $seen = $quotation->submitted_at->getTimestamp();

    $this->travel(5)->minutes();
    $this->quotations->withdraw($quotation, $this->paolo);
    $this->quotations->save($quotation, $this->paolo, pricingOf($this->inquiry, ['discount' => '40']));
    $this->quotations->submit($quotation, $this->paolo);

    $this->actingAs($this->rafael)->post(route('owner.approvals.decide', $quotation), ['decision' => 'approved', 'version' => $seen])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');
    expect($quotation->refresh()->load('approval')->isApprovedByOwner())->toBeFalse();
});

test('a revision shows what changed from the one before', function () {
    $first = submittedFor($this->inquiry, $this->paolo);
    $this->quotations->decide($first, $this->rafael, QuotationDecision::Approved);
    $this->quotations->respond($first, $this->inquiry->client->user, QuotationResponseDecision::Changes, 'Make it smaller.');

    $second = $this->quotations->open($this->inquiry->refresh(), $this->paolo);
    $line = pricingOf($this->inquiry)['items'][0];
    $this->quotations->save($second, $this->paolo, pricingOf($this->inquiry, [
        'items' => [
            [...$line, 'quantity' => '1.42'],
            [...$line, 'name' => 'Sink cut-out', 'details' => null, 'unit' => 'pc', 'quantity' => '1', 'unit_price' => '4500'],
        ],
        'discount' => '5',
        'delivery' => '6500',
    ]));
    $this->quotations->submit($second, $this->paolo);

    $changes = $this->actingAs($this->rafael)->get(route('owner.approvals.show', $second))->inertiaProps('quotation.changes');

    // 1.42 × 18,500 + 4,500 = 30,770, less 5% = 29,231.50, plus 6,500 = 35,731.50, plus 12% VAT.
    expect(collect($changes)->map(fn (array $row): array => array_values($row))->all())->toBe([
        ['Staircase, Imperial Gold', '1.92 sqm', '1.42 sqm', '−0.5 sqm'],
        ['Staircase, Sink cut-out', 'None', 'Sink cut-out, 1 pc', 'Added'],
        ['One project', '₱35,520.00', '₱30,770.00', '−₱4,750.00'],
        ['Discount, 0% to 5%', '₱0.00', '−₱1,538.50', '−₱1,538.50'],
        ['Delivery', '₱0.00', '₱6,500.00', '+₱6,500.00'],
        ['VAT, 12%', '₱4,262.40', '₱4,287.78', '+₱25.38'],
        ['Total', '₱39,782.40', '₱40,019.28', '+₱236.88'],
    ]);
});

test('nobody else opens the approvals', function (Role $role) {
    $quotation = submittedFor($this->inquiry, $this->paolo);

    $this->actingAs(staff($role))->get(route('owner.approvals'))->assertForbidden();
    ($this->answer)($quotation, ['decision' => 'approved'])->assertForbidden();
    $this->post(route('admin.backup.store'), [])->assertForbidden();
})->with([Role::Marketing, Role::Sales, Role::Draftsman]);

test('a backup approves for the Owner on the days they were named for', function () {
    $kim = staff(Role::Sales, 'Kim Abad');
    ($this->nameBackup)($kim, 1, 2);
    $quotation = submittedFor($this->inquiry, $this->paolo);

    // The day before.
    $this->actingAs($kim)->get(route('owner.approvals'))->assertForbidden();

    $this->travelTo(LocalTime::parse(LocalTime::now()->addDays(2)->format('Y-m-d'), '23:30'));
    $this->get(route('owner.approvals'))->assertInertia(fn (Assert $page) => $page
        ->where('quotation.id', $quotation->id)
        ->missing('names_backup')
        ->where('staff.approves', true)
        ->where('staff.counts.approvals', 1));
    $this->get(route('dashboard'))->assertRedirect(route('sales.home'));
    // They read the letter, which is not their inquiry's.
    $this->get(PrivateFiles::present($quotation->letters->first())['url'])->assertOk();

    // The day after.
    $this->travel(1)->hours();
    $this->get(route('owner.approvals'))->assertForbidden();
    $this->travel(-1)->hours();

    ($this->answer)($quotation, ['decision' => 'approved'])->assertRedirect(route('owner.approvals'));
    expect($quotation->refresh()->approval->decided_by)->toBe($kim->id);
    expect(AuditLog::query()->where('event', 'quotation.approved')->sole()->role)->toBe('sales');
    // Once it is decided, its files are not theirs to open.
    $this->get(PrivateFiles::present($quotation->letters->first())['url'])->assertForbidden();
});

test('a backup never decides on a quotation they sent', function () {
    Notification::fake();
    ($this->nameBackup)($this->paolo);
    $quotation = submittedFor($this->inquiry, $this->paolo);

    $this->actingAs($this->paolo)->get(route('owner.approvals'))->assertInertia(fn (Assert $page) => $page->has('waiting', 0)->where('staff.counts.approvals', 0));
    $this->get(route('owner.approvals.show', $quotation))->assertForbidden();
    ($this->answer)($quotation, ['decision' => 'approved'])->assertForbidden();

    // So the Owner is the one who hears about it.
    Notification::assertSentTo($this->rafael, fn (WorkNotice $notice): bool => $notice->kind === 'quotation.submitted');
    Notification::assertNotSentTo($this->paolo, fn (WorkNotice $notice): bool => $notice->kind === 'quotation.submitted');
});

test('the notices and reminders go to the backup, with a link to the quotation', function () {
    Notification::fake();
    $lea = staff(Role::Draftsman, 'Lea Gomez');
    ($this->nameBackup)($lea);
    $quotation = submittedFor($this->inquiry, $this->paolo);

    $this->travel(25)->hours();
    app(WaitingWorkReminder::class)->send();

    foreach (['quotation.submitted', 'reminder.quotation'] as $kind) {
        Notification::assertSentTo($lea, fn (WorkNotice $notice): bool => $notice->kind === $kind && $notice->url === route('owner.approvals.show', $quotation, absolute: false));
        Notification::assertNotSentTo($this->rafael, fn (WorkNotice $notice): bool => $notice->kind === $kind);
    }
});

test('naming another backup takes the place of the first, and ending one stops it at once', function () {
    [$kim, $lea] = [staff(Role::Sales, 'Kim Abad'), staff(Role::Draftsman, 'Lea Gomez')];
    ($this->nameBackup)($kim);
    ($this->nameBackup)($lea);

    $this->actingAs($kim)->get(route('owner.approvals'))->assertForbidden();
    $this->actingAs($lea)->get(route('owner.approvals'))->assertOk();

    app(ApprovalBackups::class)->end($this->rafael);
    $this->actingAs($lea)->get(route('owner.approvals'))->assertForbidden();

    expect(ApprovalBackup::query()->count())->toBe(2)
        ->and(AuditLog::query()->where('event', 'like', 'backup.%')->orderBy('id')->pluck('event')->all())->toBe(['backup.named', 'backup.named', 'backup.ended'])
        ->and(AuditLog::query()->where('event', 'backup.named')->latest('id')->first()->values->firstWhere('field', 'backup')->old_value)->toBe('Kim Abad');
});

test('only the Administrator names or ends a backup, never the Owner', function () {
    $this->actingAs($this->rafael)->post(route('admin.backup.store'), [
        'owner_id' => $this->rafael->id,
        'backup_id' => $this->paolo->id,
        'from' => LocalTime::now()->format('Y-m-d'),
        'to' => LocalTime::now()->addDays(3)->format('Y-m-d'),
    ])->assertForbidden();
    $this->delete(route('admin.backup.destroy', $this->rafael))->assertForbidden();

    expect(ApprovalBackup::query()->exists())->toBeFalse();

    $admin = staff(Role::Administrator, 'Andrea Villanueva');
    $this->actingAs($admin)->post(route('admin.backup.store'), [
        'owner_id' => $this->rafael->id,
        'backup_id' => $this->paolo->id,
        'from' => LocalTime::now()->format('Y-m-d'),
        'to' => LocalTime::now()->addDays(3)->format('Y-m-d'),
    ])->assertRedirect();

    $named = ApprovalBackup::query()->sole();
    expect($named->owner_id)->toBe($this->rafael->id)
        ->and($named->backup_id)->toBe($this->paolo->id)
        // Logged as the Administrator's doing, not the owner's.
        ->and(AuditLog::query()->where('event', 'backup.named')->sole()->user_id)->toBe($admin->id);

    $this->delete(route('admin.backup.destroy', $this->rafael))->assertRedirect();
    $this->actingAs($this->paolo)->get(route('owner.approvals'))->assertForbidden();
});
