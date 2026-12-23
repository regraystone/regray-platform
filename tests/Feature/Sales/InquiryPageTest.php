<?php

use App\Enums\InquiryStatus;
use App\Enums\QuotationDecision;
use App\Enums\QuotationResponseDecision;
use App\Enums\Role;
use App\Enums\SiteVisitDecision;
use App\Models\InquiryProject;
use App\Services\ApprovalBackups;
use App\Services\InquiryService;
use App\Services\PaymentService;
use App\Services\PrivateFiles;
use App\Services\QuotationService;
use App\Services\SiteVisitService;
use App\Support\LocalTime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    // Monday, 8 AM in Manila.
    $this->travelTo(LocalTime::parse('2027-01-11', '08:00'));
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->owner = staff(Role::Owner, 'Rafael Lim');
    $this->inquiry = qualifiedFor($this->paolo);
    $this->sales = fn (): array => $this->actingAs($this->paolo)->get(route('sales.inquiries.show', $this->inquiry))->assertOk()->inertiaProps('sales');
    $this->accept = function (): void {
        $quotations = app(QuotationService::class);
        $quotation = submittedFor($this->inquiry, $this->paolo);
        $quotations->decide($quotation, $this->owner, QuotationDecision::Approved);
        $quotations->respond($quotation, $this->inquiry->client->user, QuotationResponseDecision::Approved);
        $this->inquiry->refresh();
    };
    $this->listed = fn (array $query): array => array_column($this->actingAs($this->paolo)->get(route('sales.inquiries', $query))->inertiaProps('inquiries'), 'reference');
});

test('the payment status shows beside Quoted once Accounting bills, and the list filters by either', function () {
    ($this->accept)();
    $other = qualifiedFor($this->paolo, 'Marco Reyes');
    expect(array_column(($this->sales)()['update']['badges'], 'label'))->toBe(['Quoted']);

    app(PaymentService::class)->request($this->inquiry, staff(Role::Accounting));
    $this->inquiry->refresh();

    expect(array_column(($this->sales)()['update']['badges'], 'label'))->toBe(['Quoted', 'Awaiting payment'])
        ->and(($this->listed)(['status' => 'quoted']))->toBe([$this->inquiry->reference])
        ->and(($this->listed)(['status' => 'awaiting_payment']))->toBe([$this->inquiry->reference])
        ->and(($this->listed)(['status' => 'partially_paid']))->toBe([])
        ->and(($this->listed)(['status' => 'negotiation']))->toBe([$other->reference]);

    // The order moved on, and the payment status stays.
    $inquiries = app(InquiryService::class);
    $inquiries->changeStatus($this->inquiry, InquiryStatus::PartiallyPaid, null);
    $inquiries->changeStatus($this->inquiry->refresh(), InquiryStatus::Production, null);

    expect(array_column(($this->sales)()['update']['badges'], 'label'))->toBe(['Production', 'Partially paid'])
        ->and(($this->listed)(['status' => 'partially_paid']))->toBe([$this->inquiry->reference])
        ->and(($this->listed)(['status' => 'awaiting_payment']))->toBe([])
        ->and(($this->listed)(['status' => 'quoted']))->toBe([]);
});

test('the target date is on track, due soon or overdue while the inquiry is open', function (string $date, string $label, string $note) {
    $this->inquiry->update(['target_date' => $date]);

    expect(($this->sales)()['facts'][2])->toMatchArray(['note' => $note])
        ->and(($this->sales)()['facts'][2]['badge']['label'])->toBe($label);

    $this->inquiry->forceFill(['status' => InquiryStatus::Cancelled])->save();
    expect(($this->sales)()['facts'][2]['badge'])->toBeNull();
})->with([
    'eight days away' => ['2027-01-19', 'On track', '8 days left'],
    'seven days away' => ['2027-01-18', 'Due soon', '7 days left'],
    'today' => ['2027-01-11', 'Due soon', 'Today'],
    'yesterday' => ['2027-01-10', 'Overdue', '1 day late'],
]);

test('the list offers Edit details only until the client approves', function () {
    $row = fn (): array => $this->actingAs($this->paolo)->get(route('sales.inquiries'))->inertiaProps('inquiries.0');
    expect($row())->toMatchArray(['can_edit' => true, 'chat_id' => $this->inquiry->conversation->id, 'date' => 'Jan 11, 2027']);

    ($this->accept)();
    expect($row()['can_edit'])->toBeFalse();
});

test('each tab has its own address', function (?string $asked, string $shown) {
    $this->actingAs($this->paolo)->get(route('sales.inquiries.show', [$this->inquiry, 'tab' => $asked]))
        ->assertInertia(fn (Assert $page) => $page->component('sales/inquiry')->where('tab', $shown));
})->with([
    'none' => [null, 'overview'],
    'one of them' => ['documents', 'documents'],
    'unknown' => ['drawings', 'overview'],
]);

test('a file opens in the browser or is saved, only for who may see it', function () {
    $file = app(PrivateFiles::class)->store(UploadedFile::fake()->create('plan.pdf', 50, 'application/pdf'), 'inquiries', $this->paolo);
    $this->inquiry->projects->sole()->files()->attach($file, ['type' => InquiryProject::CLIENT_FILE]);
    $document = ($this->sales)()['documents'][0];

    expect($document['title'])->toBe('From the client')
        ->and($document['files'][0])->toMatchArray(['name' => 'plan.pdf', 'for' => 'Staircase', 'by' => 'Paolo Santiago']);

    expect($this->get($document['files'][0]['url'])->assertOk()->headers->get('content-disposition'))->toStartWith('inline')
        ->and($this->get($document['files'][0]['download_url'])->assertOk()->headers->get('content-disposition'))->toStartWith('attachment');

    $this->actingAs(staff(Role::Sales))->get(PrivateFiles::link($file, download: true))->assertForbidden();
    $this->actingAs($this->paolo)->get(route('files.show', [$file, 'download' => 1]))->assertForbidden();
});

test('an optional note is kept with the status', function () {
    $status = fn (string $action, ?string $reason) => $this->actingAs($this->paolo)->post(route('sales.inquiries.status', $this->inquiry), ['action' => $action, 'reason' => $reason]);

    $status('hold', 'The client is away.');
    $status('resume', str_repeat('a', 501))->assertSessionHasErrors('reason');
    $status('resume', 'They are back.')->assertSessionHasNoErrors();
    $this->assertDatabaseHas('audit_logs', ['event' => 'inquiry.status_changed', 'reason' => 'They are back.', 'user_id' => $this->paolo->id]);

    // The page gives the reason of the hold it is in, not of an earlier one.
    $status('hold', 'The budget is not ready.');
    expect(($this->sales)()['next']['text'])->toBe('The budget is not ready.');
});

test('a quotation that waits for the owner can be withdrawn, and nothing else set', function () {
    submittedFor($this->inquiry, $this->paolo);
    $sales = ($this->sales)();

    expect($sales['next']['title'])->toBe('The owner approves R1.')
        ->and($sales['next']['text'])->toBe('You are told as soon as Rafael Lim approves or returns it.')
        ->and($sales['update'])->toMatchArray(['actions' => [], 'why' => 'The owner is deciding on R1. Withdraw it first if the work has to pause.'])
        ->and($sales['quotations'][0]['withdraw'])->toBe("The owner can no longer approve it, and {$this->inquiry->reference} goes back to Negotiation.")
        ->and(array_column($sales['steps'], 'state', 'label'))->toMatchArray(['Qualified' => 'done', 'Owner approval' => 'current', 'Client approval' => 'locked'])->not->toHaveKey('Site visited')
        ->and($sales['breakdown']['items'][0]['amount'])->toBe('₱35,520.00')
        ->and(array_column($sales['breakdown']['costs'], 'value', 'label'))->toMatchArray(['Items' => '₱35,520.00', 'VAT, 12%' => '₱4,262.40']);
});

test('a site visit that has started asks Sales to mark it', function () {
    DB::table('ph_regions')->insert(['code' => '130000000', 'name' => 'National Capital Region', 'designation' => 'NCR', 'search_name' => 'national capital region']);
    DB::table('ph_cities')->insert(['code' => '137403000', 'name' => 'City of Pasig', 'search_name' => 'pasig', 'region_code' => '130000000', 'province_code' => null, 'is_city' => true]);
    DB::table('ph_barangays')->insert(['code' => '137403001', 'name' => 'Bagong Ilog', 'search_name' => 'bagong ilog', 'city_code' => '137403000']);
    $this->inquiry->address()->create(['barangay_code' => '137403001', 'street' => 'Mabini Street']);
    $visits = app(SiteVisitService::class);
    $steps = fn (): array => array_column(($this->sales)()['steps'], 'state', 'label');

    // The progress has the site visit only once Sales asks for one.
    expect($steps())->toHaveCount(7)->not->toHaveKey('Site visited')->toMatchArray(['Owner approval' => 'current']);

    $visit = $visits->book($this->inquiry, $this->paolo, LocalTime::parse('2027-01-13', '09:00'), 120);
    $visits->respond($visit, $this->inquiry->client->user, SiteVisitDecision::Confirmed);
    expect(($this->sales)()['next']['visit'])->toBe(['id' => $visit->id, 'label' => 'Open the visit'])
        ->and($steps())->toHaveCount(8)->toMatchArray(['Qualified' => 'done', 'Site visited' => 'current', 'Owner approval' => 'locked']);

    $this->travelTo(LocalTime::parse('2027-01-13', '10:00'));
    expect(($this->sales)()['next']['visit'])->toBe(['id' => $visit->id, 'label' => 'Mark the visit']);
});

test('the page names the backup while the owner is away', function () {
    submittedFor($this->inquiry, $this->paolo);
    app(ApprovalBackups::class)->name($this->owner, staff(Role::Marketing, 'Mia Cruz'), LocalTime::parse('2027-01-11'), LocalTime::parse('2027-01-15'));

    expect(($this->sales)()['next']['text'])->toBe('You are told as soon as Mia Cruz approves or returns it.');
});
