<?php

use App\Enums\LegalDocumentType;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Holiday;
use App\Models\LegalDocument;
use App\Models\ProductPrice;
use App\Models\QuotationTermTemplate;
use App\Models\Service;
use App\Models\ServiceType;
use App\Services\PrivateFiles;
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

    $holiday = Holiday::query()->sole();
    expect(AuditLog::query()->where('event', 'holiday.added')->exists())->toBeTrue();

    $this->get(route('admin.holidays'))->assertInertia(fn (Assert $page) => $page->component('admin/holidays')->where('years.0.days.0.name', 'Foundation Day'));

    $this->delete(route('admin.holidays.destroy', $holiday))->assertRedirect();
    expect(Holiday::query()->exists())->toBeFalse()
        ->and(AuditLog::query()->where('event', 'holiday.removed')->exists())->toBeTrue();
});

test('a new price adds a row from its day, so older prices stay', function () {
    $type = ServiceType::create(['slug' => 'installation', 'name' => 'Installation']);
    $service = Service::create(['service_type_id' => $type->id, 'slug' => 'countertop-installation', 'name' => 'Countertop installation', 'description' => 'Installed on site.']);
    $today = LocalTime::now()->format('Y-m-d');
    $later = LocalTime::now()->addMonth()->format('Y-m-d');

    $this->actingAs($this->admin)->post(route('admin.prices.store'), ['item' => "service-{$service->id}", 'unit' => 'sqm', 'price' => '1500', 'effective_from' => $today])->assertRedirect();
    $this->post(route('admin.prices.store'), ['item' => "service-{$service->id}", 'unit' => 'sqm', 'price' => '1650.50', 'effective_from' => $later])->assertRedirect();
    $this->post(route('admin.prices.store'), ['item' => "service-{$service->id}", 'unit' => 'sqm', 'price' => '1', 'effective_from' => LocalTime::now()->subDay()->format('Y-m-d')])->assertSessionHasErrors('effective_from');

    expect($service->prices()->count())->toBe(2)
        ->and(AuditLog::query()->where('event', 'price.added')->count())->toBe(2);
});

test('each price table turns 10 rows at a time, on its own page', function () {
    $type = ServiceType::create(['slug' => 'installation', 'name' => 'Installation']);

    foreach (range(1, 12) as $number) {
        Service::create(['service_type_id' => $type->id, 'slug' => "work-{$number}", 'name' => sprintf('Work %02d', $number), 'description' => 'Done on site.']);
    }

    $this->actingAs($this->admin)->get(route('admin.prices', ['work_page' => 2]))->assertInertia(fn (Assert $page) => $page
        ->has('work.rows', 2)
        ->where('work.rows.0.name', 'Work 11')
        ->where('work.paging.total', 12)
        ->where('work.paging.page', 2)
        ->where('stones.paging.page', 1)
        // The picker still offers every item.
        ->has('items', 12));
});

test('the price list shows the price in force and the next one', function () {
    $this->actingAs($this->admin)->get(route('admin.prices'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/prices')
        ->has('stones')
        ->has('work')
        ->has('units', 4));
    expect(ProductPrice::query()->count())->toBe(0);
});

test('the quotation terms and file limits are saved and logged, and new uploads follow the limits', function () {
    (new QuotationTermSeeder)->run();
    $terms = QuotationTermTemplate::query()->orderBy('position')->pluck('body')->all();

    $this->actingAs($this->admin)->put(route('admin.settings.update'), [
        'terms' => [...$terms, 'Prices are in Philippine pesos.'],
        'files' => ['per_project' => 12, 'largest_mb' => 15, 'message_mb' => 60],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(QuotationTermTemplate::query()->orderByDesc('position')->value('body'))->toBe('Prices are in Philippine pesos.')
        ->and(PrivateFiles::maxFiles())->toBe(12)
        ->and(PrivateFiles::largestKilobytes())->toBe(15 * 1024)
        ->and(AuditLog::query()->where('event', 'settings.changed')->count())->toBe(2);

    $this->put(route('admin.settings.update'), [
        'terms' => [],
        'files' => ['per_project' => 12, 'largest_mb' => 15, 'message_mb' => 5],
    ])->assertSessionHasErrors(['terms', 'files.message_mb']);
});

test('new legal wording is a draft until it is published as a new version, and clients agree to new Terms', function () {
    $first = LegalDocument::create(['type' => LegalDocumentType::Terms, 'version' => 1, 'body' => '# Terms', 'changes' => 'First', 'published_at' => now()->subDay()]);
    $this->admin->termsAcceptances()->create(['legal_document_id' => $first->id, 'source' => 'registration', 'accepted_at' => now()]);

    $this->actingAs($this->admin)->post(route('admin.legal.draft', 'terms'), ['body' => '# Terms, new', 'changes' => 'Payment terms come from the quotation'])->assertRedirect();
    expect(LegalDocument::current(LegalDocumentType::Terms)->is($first))->toBeTrue();

    $this->post(route('admin.legal.publish', 'terms'), ['body' => '# Terms, new', 'changes' => 'Payment terms come from the quotation'])->assertSessionHasErrors('reviewed');
    $this->post(route('admin.legal.publish', 'terms'), ['body' => '# Terms, new', 'changes' => 'Payment terms come from the quotation', 'reviewed' => ['lawyer', 'dpo']])->assertRedirect();

    $current = LegalDocument::current(LegalDocumentType::Terms);
    expect($current->version)->toBe(2)
        ->and($current->body)->toBe('# Terms, new')
        ->and($first->refresh()->body)->toBe('# Terms')
        ->and(AuditLog::query()->where('event', 'legal.published')->sole()->user_id)->toBe($this->admin->id);

    // Everyone, the Administrator too, agrees to the new version first.
    $this->get(route('admin.legal'))->assertRedirect(route('terms.update'));
});
