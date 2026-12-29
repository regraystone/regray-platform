<?php

use App\Enums\QuotationDecision;
use App\Enums\Role;
use App\Http\Presenters\ChatPresenter;
use App\Models\ApprovalBackup;
use App\Models\AuditLog;
use App\Models\ConversationMember;
use App\Models\Holiday;
use App\Models\Inquiry;
use App\Models\OrderVerification;
use App\Models\Quotation;
use App\Models\QuotationResponse;
use App\Models\Refund;
use App\Services\ConversationService;
use App\Services\OrderVerificationService;
use App\Services\SiteVisitService;
use App\Support\LocalTime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->admin = staff(Role::Administrator, 'Andrea Villanueva');
    $this->owner = staff(Role::Owner, 'Rafael Lim');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->carla = staff(Role::Accounting, 'Carla Mendoza');
    $this->for = fn (string $name, bool $account = true) => withAddress(qualifiedFor($this->paolo, $name, $account));
    // One of each type, a day apart, so the order is the same every time.
    $this->fill = function (): void {
        $paid = ($this->for)('Marco Reyes');
        acceptedFor($paid, $this->paolo);
        paidBy($paid, $this->carla);
        $this->travel(1)->days();
        $refunded = ($this->for)('Rosa Valdez');
        acceptedFor($refunded, $this->paolo);
        paidBy($refunded, $this->carla);
        $this->actingAs($this->paolo)->post(route('sales.inquiries.status', $refunded), ['action' => 'refund', 'amount' => '15000', 'reason' => 'The house is not built any more.'])->assertSessionHasNoErrors();
        $this->travel(1)->days();
        submittedFor(($this->for)('Rico Valdez'), $this->paolo);
        $this->travel(1)->days();
        $answered = ($this->for)('Nora Castro', false);
        offeredFor($answered, $this->paolo);
        $this->travel(1)->hours();
        app(SiteVisitService::class)->book(($this->for)('Celine Ang', false), $this->paolo, LocalTime::now()->addDays(9)->setTime(9, 0), 120);
        $this->travel(1)->hours();
    };
    $this->open = fn (string $key) => $this->actingAs($this->admin)->get(route('admin.approvals', ['item' => $key]));
});

test('the approvals hold every type that waits, and open one beside the list', function () {
    ($this->fill)();
    $quotation = Quotation::query()->whereDoesntHave('approval')->sole();

    $this->actingAs($this->admin)->get(route('admin.approvals'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/approvals')
        ->has('waiting', 5)
        ->where('waiting', fn ($waiting): bool => collect($waiting)->pluck('kind')->all() === ['Refund', 'Quotation', 'Order check', 'Client’s answer', 'Client’s answer']
            && collect($waiting)->every(fn (array $row): bool => str_contains($row['url'], '/admin/approvals?item=')))
        ->has('owners', 1)
        ->where('colleagues', fn ($people): bool => collect($people)->pluck('label')->contains('Paolo Santiago, Sales')));

    ($this->open)("quotation-{$quotation->id}")->assertInertia(fn (Assert $page) => $page->has('open.quotation'));
    ($this->open)('refund-'.Refund::query()->sole()->id)->assertInertia(fn (Assert $page) => $page->has('open.refund'));
    // One that is not waiting any more gives way to the first.
    ($this->open)('quotation-999999')->assertOk()->assertInertia(fn (Assert $page) => $page->has('open.url'));
});

test('each answer is recorded under the Administrator and leads back to the list', function () {
    ($this->fill)();
    $keys = collect($this->actingAs($this->admin)->get(route('admin.approvals'))->inertiaProps('waiting'))
        ->map(fn (array $row): string => str($row['url'])->after('item=')->toString());
    $to = fn (string $start): string => $keys->first(fn (string $key): bool => str_starts_with($key, $start));

    ($this->open)($to('order-'))->assertInertia(fn (Assert $page) => $page->has('open.check'));
    ($this->open)($to('answer-quotation-'))->assertInertia(fn (Assert $page) => $page->has('open.answer')->has('open.recorded'));
    ($this->open)($to('answer-visit-'))->assertInertia(fn (Assert $page) => $page->has('open.answer'));

    $quotation = Quotation::query()->findOrFail(str($to('quotation-'))->after('quotation-')->toString());
    $this->post(route('owner.approvals.decide', $quotation), ['version' => $quotation->submitted_at->getTimestamp(), 'decision' => 'approved'])
        ->assertSessionHasNoErrors()->assertRedirect(route('admin.approvals'));
    $this->post(route('owner.refunds.decide', Refund::query()->sole()), ['decision' => 'approved'])
        ->assertSessionHasNoErrors()->assertRedirect(route('admin.approvals'));
    $this->post(route('records.checks.store', Inquiry::query()->findOrFail((int) str($to('order-'))->after('order-')->toString())), ['checks' => ['quotation', 'approval', 'payments', 'client', 'files', 'preorders']])
        ->assertSessionHasNoErrors()->assertRedirect(route('admin.approvals'));
    $answered = LocalTime::now()->subMinutes(30);
    $this->post(route('records.approvals.store'), [
        'item' => str($to('answer-quotation-'))->after('answer-')->toString(),
        'date' => $answered->format('Y-m-d'),
        'time' => $answered->format('H:i'),
        'proof' => UploadedFile::fake()->create('signed.pdf', 30, 'application/pdf'),
        'checks' => ['0', '1'],
    ])->assertSessionHasNoErrors()->assertRedirect(route('admin.approvals'));

    expect($quotation->refresh()->approval->decision)->toBe(QuotationDecision::Approved)
        ->and($quotation->approval->decided_by)->toBe($this->admin->id)
        ->and(Refund::query()->sole()->decided_by)->toBe($this->admin->id)
        ->and(OrderVerification::query()->sole()->verified_by)->toBe($this->admin->id)
        ->and(QuotationResponse::query()->where('quotation_id', str($to('answer-quotation-'))->after('answer-quotation-')->toString())->sole()->recorded_by)->toBe($this->admin->id)
        ->and(AuditLog::query()->where('event', 'quotation.approved')->latest('id')->first()->role)->toBe('administrator');

    $this->get(route('admin.approvals'))->assertInertia(fn (Assert $page) => $page->has('waiting', 1));
});

test('the backup of the owner shows on the approvals, and ends', function () {
    $day = LocalTime::now()->format('Y-m-d');
    $this->actingAs($this->admin)->post(route('admin.backup.store'), ['owner_id' => $this->owner->id, 'backup_id' => $this->paolo->id, 'from' => $day, 'to' => $day])->assertSessionHasNoErrors();

    $this->get(route('admin.approvals'))->assertInertia(fn (Assert $page) => $page
        ->where('owners.0.backup', ['id' => $this->paolo->id, 'name' => 'Paolo Santiago', 'from' => $day, 'to' => $day]));

    $this->delete(route('admin.backup.destroy', $this->owner))->assertRedirect();
    $this->get(route('admin.approvals'))->assertInertia(fn (Assert $page) => $page->where('owners.0.backup', null));
    expect(ApprovalBackup::query()->count())->toBeGreaterThan(0);
});

test('Home counts what waits, and names the longest', function () {
    ($this->fill)();
    DB::table('failed_jobs')->insert(['uuid' => fake()->uuid(), 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => 'Error', 'failed_at' => now()]);
    $holiday = Holiday::query()->create(['holiday_date' => LocalTime::now()->addDay()->format('Y-m-d'), 'name' => 'Rizal Day']);
    Holiday::query()->create(['holiday_date' => LocalTime::now()->subDay()->format('Y-m-d'), 'name' => 'Past day']);

    $this->actingAs($this->admin)->get(route('admin.home'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/home')
        ->where('figures.approvals', 5)
        ->where('figures.oldest', '3 days')
        ->where('figures.inquiries', 5)
        ->where('waiting.0.key', 'approvals')
        ->where('waiting.0.title', '5 approvals are waiting')
        ->where('waiting.0.body', '1 quotation, 1 refund, 1 order check and 2 client’s answers.')
        ->where('waiting.1.title', '1 task failed')
        ->where('waiting.1.body', '1 other task.')
        ->has('longest', 3)
        ->where('longest.0.body', 'Marco Reyes. 3 days.')
        ->where('closed', [['id' => $holiday->id, 'name' => 'Rizal Day', 'date' => $holiday->holiday_date->format('D, M j, Y')]])
        ->has('health.parts', 3));
});

test('Home lists nothing when nothing waits', function () {
    $this->actingAs($this->admin)->get(route('admin.home'))->assertInertia(fn (Assert $page) => $page
        ->where('figures.approvals', 0)
        ->where('figures.oldest', null)
        ->where('figures.accounts', 4)
        ->where('waiting', [])
        ->where('longest', []));
});

test('the inbox names a role in full', function () {
    $tess = staff(Role::RecordsCoordinator, 'Tess Aquino');
    app(ConversationService::class)->staffChat($this->admin, $tess);

    $props = json_encode($this->actingAs($this->admin)->get(route('staff.inbox'))->assertOk()->inertiaProps());
    expect($props)->toContain('Records Coordinator')->not->toContain('Records_coordinator');
});

test('the members of a group chat show their role in full', function () {
    $inquiry = ($this->for)('Marco Reyes');
    $tess = staff(Role::RecordsCoordinator, 'Tess Aquino');
    $inquiry->conversation->members()->create(['user_id' => $tess->id, 'role' => ConversationMember::READER, 'joined_at' => now()]);

    $props = json_encode($this->actingAs($this->admin)->get(route('staff.inbox', ['chat' => $inquiry->conversation->id]))->assertOk()->inertiaProps());
    expect($props)->toContain('Records Coordinator, can read')->not->toContain('Records_coordinator');
});

test('order pages lead the Administrator to their own inquiry page, and the chat says who joined', function () {
    $inquiry = ($this->for)('Marco Reyes');
    acceptedFor($inquiry, $this->paolo);
    paidBy($inquiry, $this->carla);
    app(OrderVerificationService::class)->approve($inquiry->refresh(), $this->admin, null);

    $this->actingAs($this->admin)->get(route('operations.job-orders.show', $inquiry))
        ->assertInertia(fn (Assert $page) => $page->where('inquiry_url', route('owner.inquiries.show', $inquiry, absolute: false)));

    $chat = $inquiry->conversation->load('members.user', 'inquiry.client');
    expect($chat->messages()->where('body', 'Andrea Villanueva (Administrator) joined the chat.')->count())->toBe(1)
        ->and(ChatPresenter::name($chat, $this->admin))->toBe("{$inquiry->reference}, Marco Reyes");
});
