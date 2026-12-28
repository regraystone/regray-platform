<?php

use App\Enums\InquiryStatus;
use App\Enums\ProductType;
use App\Enums\QuotationResponseDecision;
use App\Enums\Role;
use App\Enums\SiteVisitState;
use App\Models\AuditLog;
use App\Models\FurnitureType;
use App\Models\InquiryItem;
use App\Models\Product;
use App\Models\QuotationResponse;
use App\Services\PrivateFiles;
use App\Services\SiteVisitService;
use App\Support\LocalTime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->tess = staff(Role::RecordsCoordinator, 'Tess Aquino');
    $this->carla = staff(Role::Accounting, 'Carla Mendoza');
    $this->inquiry = qualifiedFor($this->paolo, 'Nora Castro', account: false);
    $this->proof = fn (): UploadedFile => UploadedFile::fake()->create('quotation-R1-signed.pdf', 300, 'application/pdf');
    // The client answers a while after it was sent.
    $this->later = function (): void {
        $this->travel(1)->hours();
        $this->earlier = LocalTime::now()->subMinutes(30);
    };
});

test('a quotation of a client with no account waits to be recorded, and records with proof', function () {
    $quotation = offeredFor($this->inquiry, $this->paolo);
    ($this->later)();

    $this->actingAs($this->tess)->get(route('records.approvals'))->assertInertia(fn (Assert $page) => $page
        ->component('records/approvals')
        ->has('waiting', 1)
        ->where('waiting.0', [
            'url' => route('records.approvals', ['item' => "quotation-{$quotation->id}"], absolute: false),
            'kind' => 'Quotation',
            'waiting' => '1 hour',
            'heading' => "{$this->inquiry->reference} · R1",
            'who' => 'Nora Castro, by Paolo Santiago',
            'amount' => '₱39,782.40',
        ])
        ->where('open.key', "quotation-{$quotation->id}")
        ->where('open.total.value', '₱39,782.40')
        ->where('open.rows.2', ['Initial payment, 50%', '₱19,891.20'])
        ->has('open.checks', 2)
        ->where('recorded', [])
        ->where('staff.counts.answers', 1));

    $this->post(route('records.approvals.store'), [
        'item' => "quotation-{$quotation->id}",
        'date' => $this->earlier->format('Y-m-d'),
        'time' => $this->earlier->format('H:i'),
        'proof' => ($this->proof)(),
        'checks' => ['0', '1'],
    ])->assertSessionHasNoErrors()->assertRedirect(route('records.approvals'));

    $response = QuotationResponse::query()->sole();
    expect($response->decision)->toBe(QuotationResponseDecision::Approved)
        ->and($response->recorded_by)->toBe($this->tess->id)
        ->and($response->responded_at->equalTo($this->earlier->startOfMinute()))->toBeTrue()
        ->and($response->proof->original_name)->toBe('quotation-R1-signed.pdf')
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::Quoted)
        // Accounting hears of it as of any approval.
        ->and($this->carla->notifications()->where('type', 'quotation.client_approved')->count())->toBe(1);

    $log = AuditLog::query()->where('event', 'quotation.accepted')->with('values')->sole();
    expect($log->user_id)->toBe($this->tess->id)->and($log->values->pluck('field'))->toContain('answered_at');

    $this->get(route('records.approvals'))->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 0)
        ->where('open', null)
        ->where('recorded.0.what', "Quotation R1 for {$this->inquiry->reference}")
        ->where('recorded.0.proof.name', 'quotation-R1-signed.pdf'));
    $this->get(PrivateFiles::link($response->proof))->assertOk();

    // Sales reads who recorded it, and when the client said yes.
    $this->actingAs($this->paolo)->get(route('sales.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('history', fn ($history) => collect($history)->contains(fn ($entry) => $entry['title'] === 'Quotation R1 approved by the client'
            && $entry['by'] === 'Tess Aquino, Records Coordinator'
            && str_contains((string) $entry['detail'], 'Given outside the app on'))));
});

test('a recorded answer needs proof, both lines ticked, and a time after it was sent and before now', function () {
    $quotation = offeredFor($this->inquiry, $this->paolo);
    ($this->later)();
    $send = fn (array $data) => $this->actingAs($this->tess)->post(route('records.approvals.store'), [
        'item' => "quotation-{$quotation->id}",
        'date' => $this->earlier->format('Y-m-d'),
        'time' => $this->earlier->format('H:i'),
        'proof' => ($this->proof)(),
        'checks' => ['0', '1'],
        ...$data,
    ]);

    $send(['proof' => null])->assertSessionHasErrors(['proof' => 'Attach the proof.']);
    $send(['checks' => ['0']])->assertSessionHasErrors('checks');
    $later = LocalTime::now()->addHour();
    $send(['date' => $later->format('Y-m-d'), 'time' => $later->format('H:i')])->assertSessionHasErrors(['date' => 'Choose a time that has passed.']);
    $send(['date' => LocalTime::now()->subDays(3)->format('Y-m-d')])->assertSessionHasErrors('date');

    expect(QuotationResponse::query()->count())->toBe(0);
});

test('only a client with no account has answers recorded for them', function () {
    $withAccount = qualifiedFor($this->paolo, 'Marco Reyes');
    $quotation = offeredFor($withAccount, $this->paolo);
    ($this->later)();

    $this->actingAs($this->tess)->get(route('records.approvals'))->assertInertia(fn (Assert $page) => $page->has('waiting', 0));
    $this->post(route('records.approvals.store'), [
        'item' => "quotation-{$quotation->id}",
        'date' => $this->earlier->format('Y-m-d'),
        'time' => $this->earlier->format('H:i'),
        'proof' => ($this->proof)(),
        'checks' => ['0', '1'],
    ])->assertForbidden();

    expect(QuotationResponse::query()->count())->toBe(0);
});

test('a site visit date of a client with no account is confirmed with proof', function () {
    $visit = app(SiteVisitService::class)->book(withAddress($this->inquiry), $this->paolo, LocalTime::now()->addDays(3)->setTime(9, 0), 120);
    ($this->later)();

    $this->actingAs($this->tess)->get(route('records.approvals'))->assertInertia(fn (Assert $page) => $page
        ->where('waiting.0.kind', 'Site visit')
        ->where('open.key', "visit-{$visit->id}")
        ->where('open.rows.1', ['Confirms', 'Site visit'])
        ->where('open.files', []));

    $this->post(route('records.approvals.store'), [
        'item' => "visit-{$visit->id}",
        'date' => $this->earlier->format('Y-m-d'),
        'time' => $this->earlier->format('H:i'),
        'proof' => UploadedFile::fake()->image('text-message.jpg'),
        'checks' => ['0', '1'],
    ])->assertSessionHasNoErrors();

    expect($visit->refresh()->load('response')->state())->toBe(SiteVisitState::Confirmed)
        ->and($visit->response->recorded_by)->toBe($this->tess->id);
});

test('each answer has its own card, the longest waiting first, and the picked one is open', function () {
    $quotation = offeredFor($this->inquiry, $this->paolo);
    $this->travel(2)->hours();
    $visit = app(SiteVisitService::class)->book(withAddress(qualifiedFor($this->paolo, 'Ben Salazar', account: false)), $this->paolo, LocalTime::now()->addDays(3)->setTime(9, 0), 120);
    $this->actingAs($this->tess);

    $this->get(route('records.approvals'))->assertInertia(fn (Assert $page) => $page
        ->where('waiting', fn ($cards) => collect($cards)->pluck('kind')->all() === ['Quotation', 'Site visit'])
        ->where('open.key', "quotation-{$quotation->id}"));
    $this->get(route('records.approvals', ['item' => "visit-{$visit->id}"]))->assertInertia(fn (Assert $page) => $page
        ->where('open.key', "visit-{$visit->id}")
        ->where('open.client', 'Ben Salazar'));
});

test('the Records Coordinator is told of an approval to record, and reminded once after a day', function () {
    $quotation = offeredFor($this->inquiry, $this->paolo);
    $visit = app(SiteVisitService::class)->book(withAddress(qualifiedFor($this->paolo, 'Ben Salazar', account: false)), $this->paolo, LocalTime::now()->addDays(5)->setTime(9, 0), 120);
    $urls = fn (string $kind): array => $this->tess->notifications()->where('type', $kind)->get()->pluck('data.url')->sort()->values()->all();
    $both = [
        route('records.approvals', ['item' => "quotation-{$quotation->id}"], absolute: false),
        route('records.approvals', ['item' => "visit-{$visit->id}"], absolute: false),
    ];

    expect($urls('answer.waiting'))->toBe($both);
    $this->artisan('work:remind');
    expect($urls('reminder.answer'))->toBe([]);

    $this->travel(25)->hours();
    $this->artisan('work:remind');
    $this->artisan('work:remind');
    expect($urls('reminder.answer'))->toBe($both);
});

test('a client who can answer in their account leaves nothing to record', function () {
    offeredFor(qualifiedFor($this->paolo, 'Dana Robles'), $this->paolo);
    $this->travel(25)->hours();
    $this->artisan('work:remind');

    expect($this->tess->notifications()->whereIn('type', ['answer.waiting', 'reminder.answer'])->count())->toBe(0);
});

test('a recorded approval that stops for lack of stock tells Sales once, and nobody else', function () {
    $mario = staff(Role::SupplyOperations, 'Mario Pascual');
    $table = Product::query()->create(['type' => ProductType::Furniture, 'name' => 'Duo Table', 'slug' => 'duo-table']);
    $table->furniture()->create(['furniture_type_id' => FurnitureType::query()->create(['slug' => 'tables-test', 'name' => 'Tables'])->id, 'is_finished' => true]);
    $item = InquiryItem::query()->create(['inquiry_project_id' => $this->inquiry->projects->first()->id, 'position' => 1, 'product_id' => $table->id, 'quantity' => 1]);
    $quotation = offeredFor($this->inquiry, $this->paolo, ['items' => [['inquiry_project_id' => $item->inquiry_project_id, 'inquiry_item_id' => $item->id, 'name' => 'Duo Table', 'unit' => 'pc', 'quantity' => '1', 'unit_price' => '18000']]]);
    ($this->later)();
    $record = fn () => $this->actingAs($this->tess)->post(route('records.approvals.store'), [
        'item' => "quotation-{$quotation->id}", 'date' => $this->earlier->format('Y-m-d'), 'time' => $this->earlier->format('H:i'), 'proof' => ($this->proof)(), 'checks' => ['0', '1'],
    ])->assertInertiaFlash('toast.message', 'Duo Table is no longer in stock for this order. Sales will send a revision without it.');

    $record();
    $record();

    expect($quotation->refresh()->response)->toBeNull()
        ->and($this->paolo->notifications()->where('type', 'stock.short')->sole()->data['body'])->toStartWith('Nora Castro could not approve R1: Duo Table is no longer in stock.')
        // The order is not paid, so they cannot open it.
        ->and($mario->notifications()->count())->toBe(0);
});
