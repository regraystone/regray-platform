<?php

use App\Enums\BookingStatus;
use App\Enums\LegalDocumentType;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Holiday;
use App\Models\LegalDocument;
use App\Models\QuotationTermTemplate;
use App\Models\Setting;
use App\Models\ShowroomBooking;
use App\Services\Catalog\CatalogFiles;
use App\Services\PrivateFiles;
use App\Services\StockPhotos;
use App\Support\LocalTime;
use Database\Seeders\QuotationTermSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = staff(Role::Administrator, 'Andrea Villanueva');
});

test('a holiday is added once, logged, and can be taken off again', function () {
    $day = LocalTime::now()->addDays(10)->format('Y-m-d');

    $this->actingAs($this->admin)->post(route('admin.holidays.store'), ['date' => $day, 'name' => 'Foundation Day'])->assertRedirect();
    $this->post(route('admin.holidays.store'), ['date' => $day, 'name' => 'Again'])->assertSessionHasErrors('date');
    $this->post(route('admin.holidays.store'), ['date' => LocalTime::now()->subDay()->format('Y-m-d'), 'name' => 'Past'])->assertSessionHasErrors('date');
    $this->post(route('admin.holidays.store'), ['date' => LocalTime::now()->addDays(11)->format('Y-m-d'), 'name' => str_repeat('a', 101)])->assertSessionHasErrors('name');

    $holiday = Holiday::query()->sole();
    expect(AuditLog::query()->where('event', 'holiday.added')->exists())->toBeTrue();

    $this->get(route('admin.holidays'))->assertInertia(fn (Assert $page) => $page->component('admin/holidays')->where('holidays.0.name', 'Foundation Day'));

    $this->delete(route('admin.holidays.destroy', $holiday))->assertRedirect();
    expect(Holiday::query()->exists())->toBeFalse()
        ->and(AuditLog::query()->where('event', 'holiday.archived')->exists())->toBeTrue();
});

test('only the administrator opens and changes the rules', function (string $method, string $route, array $parameters) {
    foreach ([staff(Role::Owner), staff(Role::Marketing), leadOf()->client->user] as $user) {
        $this->actingAs($user)->{$method}(route($route, $parameters))->assertForbidden();
    }
})->with([
    ['get', 'admin.terms', []], ['post', 'admin.terms.store', []], ['put', 'admin.terms.update', [1]], ['post', 'admin.terms.move', [1]], ['delete', 'admin.terms.destroy', [1]],
    ['get', 'admin.limits', []], ['put', 'admin.limits.update', []],
    ['get', 'admin.legal', []], ['post', 'admin.legal.draft', ['terms']], ['post', 'admin.legal.publish', ['terms']],
    ['get', 'admin.holidays', []], ['post', 'admin.holidays.store', []],
]);

test('the holidays page shows who added and archived one, and what is booked that day', function () {
    $day = LocalTime::now()->addDays(10);
    $this->actingAs($this->admin)->post(route('admin.holidays.store'), ['date' => $day->format('Y-m-d'), 'name' => 'Foundation Day']);
    Holiday::create(['holiday_date' => $day->addDay()->format('Y-m-d'), 'name' => 'Company outing']);
    ShowroomBooking::create(['lead_id' => leadOf()->id, 'starts_at' => $day->setTime(10, 0)->utc(), 'ends_at' => $day->setTime(11, 0)->utc(), 'status' => BookingStatus::Confirmed, 'created_by' => $this->admin->id]);

    $this->get(route('admin.holidays'))->assertInertia(fn (Assert $page) => $page
        ->where('holidays.0.added_by', 'Andrea Villanueva')->where('holidays.0.visits', ['showroom' => 1, 'site' => 0])->where('holidays.0.projects', 0)
        ->where('holidays.1.added_by', 'The system'));
    $this->get(route('admin.holidays', ['q' => 'outing']))->assertInertia(fn (Assert $page) => $page->has('holidays', 1)->where('holidays.0.name', 'Company outing'));

    $this->delete(route('admin.holidays.destroy', Holiday::query()->firstWhere('name', 'Company outing')));
    $this->get(route('admin.holidays'))->assertInertia(fn (Assert $page) => $page->has('holidays', 1));
    $this->get(route('admin.holidays', ['status' => 'archived']))->assertInertia(fn (Assert $page) => $page->has('holidays', 1)->where('holidays.0.archived.by', 'Andrea Villanueva'));
});

test('the quotation terms are added, changed, moved and removed one by one, and logged', function () {
    (new QuotationTermSeeder)->run();
    $bodies = fn (): array => QuotationTermTemplate::query()->orderBy('position')->pluck('body')->all();
    $first = $bodies();
    $this->actingAs($this->admin)->get(route('admin.terms'))->assertInertia(fn (Assert $page) => $page->component('admin/terms')->has('terms', count($first)));

    $this->post(route('admin.terms.store'), ['body' => ''])->assertSessionHasErrors('body');
    $this->post(route('admin.terms.store'), ['body' => "Prices are in pesos.\r\n- No exceptions"])->assertRedirect();
    $term = QuotationTermTemplate::query()->orderByDesc('position')->first();
    expect($bodies())->toBe([...$first, "Prices are in pesos.\n- No exceptions"]);

    $this->put(route('admin.terms.update', $term->id), ['body' => 'Prices are in Philippine pesos.'])->assertRedirect();
    $this->post(route('admin.terms.move', $term->id), ['to' => 'down'])->assertRedirect();
    expect($bodies())->toBe([...$first, 'Prices are in Philippine pesos.']);
    $this->post(route('admin.terms.move', $term->id), ['to' => 'up'])->assertRedirect();
    expect($bodies())->toBe([...array_slice($first, 0, -1), 'Prices are in Philippine pesos.', last($first)]);

    $this->delete(route('admin.terms.destroy', $term->id))->assertRedirect();
    expect($bodies())->toBe($first)
        ->and(QuotationTermTemplate::query()->orderBy('position')->pluck('position')->all())->toBe(range(1, count($first)))
        ->and(AuditLog::query()->where('event', 'settings.changed')->count())->toBe(4);
    $this->put(route('admin.terms.update', $term->id), ['body' => 'Gone'])->assertRedirect();
    expect(QuotationTermTemplate::query()->where('body', 'Gone')->exists())->toBeFalse();

    QuotationTermTemplate::query()->where('position', '>', 1)->delete();
    $this->delete(route('admin.terms.destroy', QuotationTermTemplate::query()->sole()->id));
    expect(QuotationTermTemplate::query()->count())->toBe(1);
});

test('the file limits are saved and logged, new uploads and the pages follow them, and photos keep their own', function () {
    $this->actingAs($this->admin)->put(route('admin.limits.update'), ['per_project' => 12, 'largest_mb' => 15, 'message_mb' => 60])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(PrivateFiles::maxFiles())->toBe(12)
        ->and(PrivateFiles::largestKilobytes())->toBe(15 * 1024)
        ->and(AuditLog::query()->where('event', 'settings.changed')->sole()->values()->count())->toBe(3)
        ->and(CatalogFiles::RULES)->toContain('max:10240')
        ->and(StockPhotos::rules()['photos.*'])->toContain('max:10240');
    $this->get(route('admin.limits'))->assertInertia(fn (Assert $page) => $page->component('admin/limits')
        ->where('limits', ['per_project' => 12, 'largest_mb' => 15, 'message_mb' => 60])
        ->where('uploads', ['files' => 12, 'at_once' => (int) ini_get('max_file_uploads'), 'file_mb' => 15, 'total_mb' => 60])
        ->has('changes', 3)->where('changes.0.by', 'Andrea Villanueva'));

    $this->put(route('admin.limits.update'), ['per_project' => 12, 'largest_mb' => 15, 'message_mb' => 60]);
    expect(AuditLog::query()->where('event', 'settings.changed')->count())->toBe(1);

    $this->put(route('admin.limits.update'), ['per_project' => 0, 'largest_mb' => 15, 'message_mb' => 5])->assertSessionHasErrors(['per_project', 'message_mb']);
    // PHP drops files past its own limit, so nobody is promised more.
    $this->put(route('admin.limits.update'), ['per_project' => (int) ini_get('max_file_uploads') + 1, 'largest_mb' => 15, 'message_mb' => 60])->assertSessionHasErrors('per_project');
    Setting::query()->where('name', 'files.per_project')->update(['value' => json_encode(50)]);
    app()->forgetScopedInstances();
    expect(PrivateFiles::maxFiles())->toBe(min(50, (int) ini_get('max_file_uploads')));
});

test('new legal wording is a draft until it is published as a new version, and clients agree to new Terms', function () {
    $first = LegalDocument::create(['type' => LegalDocumentType::Terms, 'version' => 1, 'body' => '# Terms', 'changes' => 'First', 'published_at' => now()->subDay()]);
    $this->admin->termsAcceptances()->create(['legal_document_id' => $first->id, 'source' => 'registration', 'accepted_at' => now()]);

    $seen = function (): string {
        $wording = null;
        $this->actingAs($this->admin)->get(route('admin.legal', ['type' => 'terms']))->assertInertia(function (Assert $page) use (&$wording): void {
            $page->reloadOnly('wording', function (Assert $part) use (&$wording): void {
                $wording = $part->toArray()['props']['wording'];
            });
        });

        return $wording['seen'];
    };
    $old = $seen();

    $this->actingAs($this->admin)->post(route('admin.legal.draft', 'terms'), ['body' => '# Terms, new', 'changes' => 'Payment terms come from the quotation', 'seen' => $old])->assertRedirect();
    expect(LegalDocument::current(LegalDocumentType::Terms)->is($first))->toBeTrue()
        ->and(AuditLog::query()->where('event', 'legal.drafted')->exists())->toBeTrue();

    $this->get(route('admin.legal', ['type' => 'terms']))->assertInertia(fn (Assert $page) => $page->component('admin/legal')->missing('wording')
        ->where('pages.0.next', 2)->where('pages.0.agreed', 0)->has('pages.0.versions', 1)
        ->reloadOnly('wording', fn (Assert $part) => $part->where('wording.body', '# Terms, new')));

    $this->post(route('admin.legal.publish', 'terms'), ['body' => '# Terms, new', 'changes' => 'Payment terms come from the quotation'])->assertSessionHasErrors('reviewed');
    $this->post(route('admin.legal.publish', 'terms'), ['body' => '# Terms, new', 'changes' => 'Payment terms come from the quotation', 'reviewed' => ['lawyer', 'lawyer']])->assertSessionHasErrors('reviewed.0');
    $this->post(route('admin.legal.publish', 'terms'), ['body' => '# Terms', 'changes' => 'Nothing', 'seen' => $seen(), 'reviewed' => ['lawyer', 'dpo']]);
    expect(LegalDocument::current(LegalDocumentType::Terms)->is($first))->toBeTrue();

    // Someone who opened the page before that draft was saved does not write over it.
    foreach (['draft', 'publish'] as $action) {
        $this->post(route("admin.legal.{$action}", 'terms'), ['body' => '# Terms, old window', 'changes' => 'Old', 'seen' => $old, 'reviewed' => ['lawyer', 'dpo']])->assertRedirect();
    }
    expect(LegalDocument::query()->where('type', LegalDocumentType::Terms)->orderBy('version')->pluck('body')->all())->toBe(['# Terms', '# Terms, new'])
        ->and(LegalDocument::current(LegalDocumentType::Terms)->is($first))->toBeTrue();

    $this->post(route('admin.legal.publish', 'terms'), ['body' => '# Terms, new', 'changes' => 'Payment terms come from the quotation', 'seen' => $seen(), 'reviewed' => ['lawyer', 'dpo']])->assertRedirect();

    $current = LegalDocument::current(LegalDocumentType::Terms);
    expect($current->version)->toBe(2)
        ->and($current->body)->toBe('# Terms, new')
        ->and($first->refresh()->body)->toBe('# Terms')
        ->and(AuditLog::query()->where('event', 'legal.published')->sole()->user_id)->toBe($this->admin->id);

    // Everyone, the Administrator too, agrees to the new version first.
    $this->get(route('admin.legal'))->assertRedirect(route('terms.update'));
});
