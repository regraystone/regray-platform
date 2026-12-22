<?php

use App\Enums\InquiryStatus;
use App\Enums\QuotationResponseDecision;
use App\Enums\Role;
use App\Enums\SiteVisitState;
use App\Models\AuditLog;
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
        ->where('inquiry.client', 'Nora Castro')
        ->where('options.0.key', "quotation-{$quotation->id}")
        ->where('options.0.label', 'Quotation R1, ₱39,782.40')
        ->where('options.0.summary.3', ['label' => 'Initial payment, 50%', 'value' => '₱19,891.20'])
        ->has('options.0.checks', 2)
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
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::AwaitingPayment)
        // Accounting hears of it as of any approval.
        ->and($this->carla->notifications()->where('type', 'quotation.client_approved')->count())->toBe(1);

    $log = AuditLog::query()->where('event', 'quotation.accepted')->with('values')->sole();
    expect($log->user_id)->toBe($this->tess->id)->and($log->values->pluck('field'))->toContain('answered_at');

    $this->get(route('records.approvals'))->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 0)
        ->where('inquiry', null)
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
        ->where('options.0.key', "visit-{$visit->id}")
        ->where('options.0.summary.1.value', 'Site visit'));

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
