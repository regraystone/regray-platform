<?php

use App\Enums\QuotationDecision;
use App\Enums\Role;
use App\Http\Presenters\AuditPresenter;
use App\Models\AuditLog;
use App\Queries\AuditTrail;
use App\Services\AuditExport;
use App\Services\AuditLogger;
use App\Services\ConversationService;
use App\Services\InquiryService;
use App\Services\QuotationService;
use App\Support\LocalTime;
use Database\Seeders\QuotationTermSeeder;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Reader\XLSX\Reader;

beforeEach(function () {
    Storage::fake('local');
    (new QuotationTermSeeder)->run();
    $this->rafael = staff(Role::Owner, 'Rafael Lim');
    $this->bea = staff(Role::Marketing, 'Bea Navarro');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->entries = fn (array $query = []) => collect($this->actingAs($this->rafael)->get(route('owner.audit-log', $query))->assertOk()->inertiaProps('entries'));
    $this->excel = function (array $query = []): array {
        $path = app(AuditExport::class)->write((new AuditTrail)->entries(['q' => '', 'history' => null, 'person' => null, 'from' => null, 'to' => null, ...$query]));
        $reader = new Reader;
        $reader->open($path);
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row;
            }
        }

        $reader->close();
        $zip = new ZipArchive;
        $zip->open($path);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);

        return [$rows, $sheet];
    };
});

test('every entry says who changed what, from what to what', function () {
    $inquiry = qualifiedFor($this->paolo, marketing: $this->bea);
    app(InquiryService::class)->hold($inquiry, $this->paolo, 'The client is away.');

    $entry = ($this->entries)(['history' => 'status'])->first();

    expect($entry)->toMatchArray([
        'title' => 'Inquiry status',
        'from' => 'Negotiation',
        'to' => 'On hold',
        'who' => 'Paolo Santiago',
        'role' => 'Sales',
        'reason' => 'The client is away.',
        'about' => $inquiry->reference,
        'reference' => $inquiry->reference,
    ])->and($entry['kind']['label'])->toBe('Status');
});

test('the log is filtered by history, person, inquiry, client and date', function () {
    $this->travelTo(LocalTime::parse('2026-12-14', '09:00'));
    $inquiry = qualifiedFor($this->paolo, 'Andrea Villanueva', marketing: $this->bea);
    $this->travelTo(LocalTime::parse('2026-12-15', '23:30'));
    $quotation = submittedFor($inquiry, $this->paolo);
    $this->travelTo(LocalTime::parse('2026-12-16', '09:00'));
    app(QuotationService::class)->decide($quotation, $this->rafael, QuotationDecision::Approved);
    app(AuditLogger::class)->record(null, 'booking.expired', leadOf($this->bea, 'Dana Ilagan', phone: '09175551001')->bookings()->create([
        'starts_at' => LocalTime::parse('2026-12-17', '10:00'), 'ends_at' => LocalTime::parse('2026-12-17', '11:00'), 'status' => 'expired', 'created_by' => $this->bea->id,
    ]));

    expect(($this->entries)(['history' => 'approval'])->pluck('title')->all())->toBe(['Quotation R1 approved by the owner'])
        ->and(($this->entries)(['history' => 'inquiry'])->pluck('kind.label')->unique()->values()->all())->toEqualCanonicalizing(['Inquiry', 'Lead'])
        ->and(($this->entries)(['person' => (string) $this->rafael->id])->pluck('who')->unique()->all())->toBe(['Rafael Lim'])
        ->and(($this->entries)(['person' => 'system', 'history' => 'schedule'])->pluck('title')->all())->toBe(['Showroom visit expired'])
        ->and(($this->entries)(['person' => 'system'])->first())->toMatchArray(['who' => 'System', 'role' => 'Automatic', 'about' => 'Dana Ilagan', 'reference' => null])
        ->and(($this->entries)(['q' => 'dana'])->pluck('about')->unique()->all())->toBe(['Dana Ilagan'])
        ->and(($this->entries)(['q' => $inquiry->reference])->pluck('about')->unique()->all())->toBe([$inquiry->reference])
        // Late in the evening in Manila is still that day.
        ->and(($this->entries)(['from' => '2026-12-15', 'to' => '2026-12-15'])->pluck('date')->unique()->all())->toBe(['Dec 15, 2026'])
        // A date that cannot be read is left out.
        ->and(($this->entries)(['from' => 'soon']))->not->toBeEmpty();
});

test('the pages go back in time', function () {
    foreach (range(1, 25) as $second) {
        $this->travelTo(LocalTime::parse('2026-12-14', '09:00')->addSeconds($second));
        app(AuditLogger::class)->record($this->paolo, 'account.password_changed', $this->paolo);
    }

    $this->actingAs($this->rafael)->get(route('owner.audit-log', ['page' => 2]))->assertInertia(fn (Assert $page) => $page
        ->where('total', 25)
        ->where('pages', 2)
        ->where('first', 21)
        ->has('entries', 5)
        ->where('entries.4.exact', '9:00:01 AM'));
    // Past the last one.
    $this->get(route('owner.audit-log', ['page' => 9]))->assertInertia(fn (Assert $page) => $page->where('page', 2));
});

test('what was said in a chat the Owner may not open stays hidden', function () {
    $chats = app(ConversationService::class);
    $inquiry = qualifiedFor($this->paolo, marketing: $this->bea);
    $said = function ($chat) use ($chats): void {
        $message = $chats->send($chat, $this->paolo, 'Before the change');
        $chats->edit($message, $this->paolo, 'After the change');
    };
    $said($inquiry->conversation);
    $said($chats->staffChat($this->paolo, $this->bea));

    [$staff, $group] = ($this->entries)(['history' => 'chat'])->where('title', 'Message edited')->values()->all();

    expect($staff['values'])->toBe([])
        ->and($group['values'])->toBe([['label' => 'Message', 'old' => 'Before the change', 'new' => 'After the change']]);
});

test('every history of the filters is known, and each event is in one', function () {
    $events = array_merge(...array_values(AuditPresenter::EVENTS));

    expect($events)->toBe(array_unique($events))
        ->and(array_diff(array_keys(AuditPresenter::EVENTS), array_keys(AuditPresenter::KINDS)))->toBe([])
        ->and(AuditPresenter::kind('lead.claimed'))->toBe('inquiry');
});

test('the log downloads as an Excel file, with the same filters', function () {
    $inquiry = qualifiedFor($this->paolo, marketing: $this->bea);
    app(InquiryService::class)->hold($inquiry, $this->paolo, '=HYPERLINK("https://example.com")');

    $response = $this->actingAs($this->rafael)->get(route('owner.audit-log.export', ['history' => 'status']))->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('audit-log-'.LocalTime::now()->format('Y-m-d').'.xlsx');

    [$rows, $sheet] = ($this->excel)(['history' => 'status']);
    $held = $rows[1]->toArray();

    expect($rows)->toHaveCount(1 + AuditLog::query()->where('event', 'inquiry.status_changed')->count())
        ->and($rows[0]->toArray()[0])->toBe('Date')
        ->and($held[2])->toBe('Paolo Santiago')
        ->and($held[6])->toBe('Status: Negotiation')
        ->and($held[7])->toBe('Status: On hold')
        // A reason that looks like a formula stays text.
        ->and($sheet)->toContain('t="inlineStr"><is><t>=HYPERLINK(')
        ->and($sheet)->not->toContain('<f>');
});

test('only the Owner reads the audit log', function (Role $role) {
    $this->actingAs(staff($role))->get(route('owner.audit-log'))->assertForbidden();
    $this->get(route('owner.audit-log.export'))->assertForbidden();
})->with([Role::Marketing, Role::Sales, Role::Draftsman]);
