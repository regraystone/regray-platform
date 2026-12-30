<?php

use App\Catalog\CatalogList;
use App\Enums\ProductType;
use App\Enums\Role;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\CareTip;
use App\Models\Choice;
use App\Models\DetailField;
use App\Models\EdgeProfile;
use App\Models\File;
use App\Models\Finish;
use App\Models\FinishedProject;
use App\Models\FurnitureType;
use App\Models\Holiday;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\Size;
use App\Models\StoneType;
use App\Models\Thickness;
use App\Support\LocalTime;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // The pages are checked by their Inertia props, not their built scripts.
    $this->withoutVite();
    $this->admin = staff(Role::Administrator, 'Nina Valdez');
    $this->actingAs($this->admin);

    $this->file = File::create(['disk' => 'public', 'path' => 'brands/regray.png', 'original_name' => 'regray.png', 'mime_type' => 'image/png', 'size_bytes' => 10]);
    $this->brand = fn (string $slug, string $name, bool $archived = true): Brand => Brand::create([
        'slug' => $slug, 'name' => $name, 'logo_file_id' => $this->file->id, 'is_active' => true, 'archived_at' => $archived ? now() : null,
    ]);
    $this->restore = fn (string $type, int $id) => $this->from(route('admin.catalog.brands'))
        ->post(route('admin.catalog.restore', [$type, $id]))->assertRedirect(route('admin.catalog.brands'));
});

test('only someone who manages the catalog brings items back', function () {
    $brand = ($this->brand)('old-stone', 'Old Stone');
    $holiday = Holiday::create(['holiday_date' => LocalTime::now()->addDays(10)->format('Y-m-d'), 'name' => 'Foundation Day', 'archived_at' => now()]);
    $this->actingAs(staff(Role::Sales));

    $this->post(route('admin.catalog.restore', ['brand', $brand->id]))->assertForbidden();
    $this->post(route('admin.holidays.restore', $holiday->id))->assertForbidden();

    expect($brand->refresh()->archived_at)->not->toBeNull()->and(Holiday::query()->exists())->toBeFalse();
});

test('a brand is listed under Archived only, and comes back hidden with its audit entry', function () {
    $brand = ($this->brand)('old-stone', 'Old Stone');
    ($this->brand)('regray-stone', 'Regray Stone', false);

    $this->get(route('admin.catalog.brands'))->assertInertia(fn (Assert $page) => $page->has('brands', 1)->where('brands.0.name', 'Regray Stone')->where('brands.0.archived', null));
    $this->get(route('admin.catalog.brands', ['status' => 'archived']))->assertInertia(fn (Assert $page) => $page
        ->has('brands', 1)->where('brands.0.name', 'Old Stone')->where('brands.0.archived', LocalTime::from(now())->format('M j, Y'))->where('filters.status', 'archived'));

    ($this->restore)('brand', $brand->id);
    expect($brand->refresh()->archived_at)->toBeNull()->and($brand->is_active)->toBeFalse();

    $log = AuditLog::query()->where('event', 'catalog.restored')->sole();
    expect($log->subject_id)->toBe($brand->id)
        ->and($log->user_id)->toBe($this->admin->id)
        ->and($log->values()->where('field', 'name')->value('new_value'))->toBe('Old Stone');

    // Asked again, it is not archived any more.
    ($this->restore)('brand', $brand->id);
    expect(AuditLog::query()->where('event', 'catalog.restored')->count())->toBe(1);
});

test('a project is listed under Archived only, and comes back unpublished', function () {
    $project = FinishedProject::create(['slug' => 'villa', 'name' => 'Villa', 'location' => 'Cebu', 'completed_year' => 2025, 'overview' => 'A villa.', 'cover_file_id' => $this->file->id, 'archived_at' => now()]);

    $this->get(route('admin.catalog.projects'))->assertInertia(fn (Assert $page) => $page->has('projects', 0));
    $this->get(route('admin.catalog.projects', ['status' => 'archived']))->assertInertia(fn (Assert $page) => $page->has('projects', 1)->where('projects.0.name', 'Villa'));

    ($this->restore)('project', $project->id);
    expect($project->refresh()->archived_at)->toBeNull()->and($project->published_at)->toBeNull();
});

test('an item of every list is listed under Archived only, and comes back', function (string $key, Closure $make) {
    $item = $make();
    $item->forceFill(['archived_at' => now()])->save();
    $page = CatalogList::from($key);

    $this->get(route('admin.catalog.list', $key))->assertInertia(fn (Assert $page) => $page->has('rows', 0));
    $this->get(route('admin.catalog.list', [$key, 'status' => 'archived']))->assertInertia(fn (Assert $page) => $page
        ->has('rows', 1)->where('rows.0.id', $item->id)->where('rows.0.archived', LocalTime::from(now())->format('M j, Y')));

    ($this->restore)($key, $item->id);
    expect($item->refresh()->archived_at)->toBeNull();

    if ($page->definition()->hasSwitch) {
        // A choice has no switch on its page, so it is offered again right away.
        expect($item->is_active)->toBe($key === 'choices');
    }
})->with([
    ['stone-types', fn () => StoneType::create(['slug' => 'onyx', 'name' => 'Onyx', 'description' => 'Translucent.'])],
    ['sizes', fn () => Size::create(['width' => 120, 'length' => 240, 'unit' => 'cm'])],
    ['thicknesses', fn () => Thickness::create(['value' => 18, 'unit' => 'mm'])],
    ['finishes', fn () => Finish::create(['name' => 'Honed'])],
    ['edge-profiles', fn () => EdgeProfile::create(['name' => 'Bullnose'])],
    ['furniture-types', fn () => FurnitureType::create(['slug' => 'table', 'name' => 'Table'])],
    ['applications', fn () => Application::create(['name' => 'Countertop'])],
    ['care-tips', fn () => CareTip::create(['tip' => 'Wipe spills at once'])],
    ['service-types', fn () => ServiceType::create(['slug' => 'stone-work', 'name' => 'Stone work'])],
    ['questions', fn () => DetailField::create(['slug' => 'shape', 'name' => 'Shape', 'scope' => 'project', 'answer_type' => 'text'])],
    ['choices', fn () => Choice::create(['slug' => 'round', 'name' => 'Round'])],
]);

test('a restored stone type or service leaves out what was archived meanwhile', function () {
    $finish = Finish::create(['name' => 'Leathered', 'description' => 'Soft texture.', 'archived_at' => now()]);
    $type = StoneType::create(['slug' => 'onyx', 'name' => 'Onyx', 'description' => 'Translucent.']);
    $type->finishes()->attach($finish, ['sort_order' => 1]);
    $archived = StoneType::create(['slug' => 'slate', 'name' => 'Slate', 'description' => 'Layered.', 'archived_at' => now()]);
    $serviceType = ServiceType::create(['slug' => 'stone-work', 'name' => 'Stone work']);
    $service = Service::create(['service_type_id' => $serviceType->id, 'slug' => 'cladding', 'name' => 'Cladding', 'description' => 'Walls.', 'fulfillment' => 'installed']);
    $service->stoneTypes()->attach([$type->id, $archived->id]);

    $this->get(route('admin.catalog.list', 'stone-types'))->assertInertia(fn (Assert $page) => $page->where('rows.0.name', 'Onyx')->where('rows.0.values.finishes', []));
    $this->get(route('admin.catalog.services'))->assertInertia(fn (Assert $page) => $page->where('services.0.values.stone_types', [(string) $type->id]));
});

test('an item stays archived while what it belongs to is archived', function () {
    $brand = ($this->brand)('old-stone', 'Old Stone');
    $type = StoneType::create(['slug' => 'onyx', 'name' => 'Onyx', 'description' => 'Translucent.', 'archived_at' => now()]);
    $product = Product::create(['type' => ProductType::Stone, 'name' => 'Honey Onyx', 'slug' => 'honey-onyx', 'brand_id' => $brand->id, 'archived_at' => now()]);
    $product->stone()->create(['stone_type_id' => $type->id, 'origin' => 'Iran']);
    $serviceType = ServiceType::create(['slug' => 'stone-work', 'name' => 'Stone work', 'archived_at' => now()]);
    $service = Service::create(['service_type_id' => $serviceType->id, 'slug' => 'cladding', 'name' => 'Cladding', 'description' => 'Walls.', 'fulfillment' => 'installed', 'archived_at' => now()]);

    ($this->restore)('product', $product->id);
    ($this->restore)('service', $service->id);
    ($this->restore)('brand', $brand->id);
    // Its stone type is still archived.
    ($this->restore)('product', $product->id);
    expect($product->refresh()->archived_at)->not->toBeNull()->and($service->refresh()->archived_at)->not->toBeNull();

    ($this->restore)('stone-types', $type->id);
    ($this->restore)('product', $product->id);
    ($this->restore)('service-types', $serviceType->id);
    ($this->restore)('service', $service->id);
    expect($product->refresh()->archived_at)->toBeNull()->and($product->is_active)->toBeFalse()
        ->and($service->refresh()->archived_at)->toBeNull()->and($service->is_active)->toBeFalse();
});

test('an item stays archived while a live one has its name', function () {
    $old = ($this->brand)('regray-stone-old', 'Regray Stone');
    ($this->brand)('regray-stone', 'REGRAY STONE', false);

    ($this->restore)('brand', $old->id);
    expect($old->refresh()->archived_at)->not->toBeNull();
});

test('Supply’s materials and unknown types cannot be brought back here', function () {
    $material = Product::create(['type' => ProductType::Supply, 'name' => 'Epoxy', 'slug' => 'epoxy', 'archived_at' => now()]);

    ($this->restore)('product', $material->id);
    expect($material->refresh()->archived_at)->not->toBeNull();

    $this->post('/admin/catalog/restore/users/1')->assertNotFound();
});

test('an archived holiday is a working day again, until it is brought back', function () {
    $day = LocalTime::now()->addDays(10);
    $date = $day->format('Y-m-d');
    $holiday = Holiday::create(['holiday_date' => $date, 'name' => 'Foundation Day']);
    $restore = fn () => $this->from(route('admin.holidays'))->post(route('admin.holidays.restore', $holiday->id))->assertRedirect(route('admin.holidays'));

    $this->delete(route('admin.holidays.destroy', $holiday))->assertRedirect();
    expect(Holiday::query()->whereDate('holiday_date', $date)->exists())->toBeFalse();
    $this->get(route('admin.holidays'))->assertInertia(fn (Assert $page) => $page->has('holidays', 0));
    $this->get(route('admin.holidays', ['status' => 'archived']))->assertInertia(fn (Assert $page) => $page
        ->where('holidays.0.name', 'Foundation Day')->where('holidays.0.archived.on', LocalTime::now()->format('M j, Y')));

    // The day can be a holiday again, and then the archived one stays archived.
    $this->post(route('admin.holidays.store'), ['date' => $date, 'name' => 'New Day'])->assertSessionHasNoErrors();
    $restore();
    expect(Holiday::query()->sole()->name)->toBe('New Day');

    $this->delete(route('admin.holidays.destroy', Holiday::query()->sole()))->assertRedirect();
    $restore();
    expect(Holiday::query()->sole()->name)->toBe('Foundation Day')
        ->and(AuditLog::query()->where('event', 'holiday.restored')->count())->toBe(1);
});

test('furniture comes back beside a returned piece or a stone with its name, but not beside another of its own', function () {
    $type = FurnitureType::create(['slug' => 'side-tables', 'name' => 'Side Tables']);
    $make = function (string $slug, bool $isFinished, bool $archived = false) use ($type): Product {
        $product = Product::create(['type' => ProductType::Furniture, 'name' => 'Duo', 'slug' => $slug, 'archived_at' => $archived ? now() : null]);
        $product->furniture()->create(['furniture_type_id' => $type->id, 'is_finished' => $isFinished]);

        return $product;
    };
    $old = $make('duo', false, true);
    $other = $make('duo-3', false, true);
    $make('duo-2', true);
    Product::create(['type' => ProductType::Stone, 'name' => 'Duo', 'slug' => 'duo-stone']);

    ($this->restore)('product', $old->id);
    ($this->restore)('product', $other->id);
    expect($old->refresh()->archived_at)->toBeNull()->and($other->refresh()->archived_at)->not->toBeNull();
});
