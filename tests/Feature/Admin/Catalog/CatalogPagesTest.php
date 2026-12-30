<?php

use App\Enums\Fulfillment;
use App\Enums\ProductType;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Choice;
use App\Models\DetailField;
use App\Models\DetailFieldOption;
use App\Models\File;
use App\Models\Finish;
use App\Models\FinishedProject;
use App\Models\FurnitureType;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\Size;
use App\Models\StockItem;
use App\Models\StoneType;
use App\Models\Thickness;
use App\Services\PriceList;
use App\Services\StockService;
use App\Support\LocalTime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // The pages are checked by their Inertia props, not their built scripts.
    $this->withoutVite();
    Storage::fake('public');
    $this->admin = staff(Role::Administrator, 'Nina Valdez');
    $this->actingAs($this->admin);

    $this->logo = File::create(['disk' => 'public', 'path' => 'brands/regray.png', 'original_name' => 'regray.png', 'mime_type' => 'image/png', 'size_bytes' => 10]);
    $this->brand = Brand::create(['slug' => 'regray-stone', 'name' => 'Regray Stone', 'logo_file_id' => $this->logo->id]);
    $this->marble = StoneType::create(['slug' => 'marble', 'name' => 'Marble', 'description' => 'Veined.']);
    $this->size = Size::create(['width' => 120, 'length' => 240, 'unit' => 'cm']);
    $this->thin = Thickness::create(['value' => 18, 'unit' => 'mm']);
    $this->thick = Thickness::create(['value' => 30, 'unit' => 'mm']);

    $this->stone = function (array $changes = []): array {
        return [
            'name' => 'Calacatta Viola',
            'brand_id' => $this->brand->id,
            'stone_type_id' => $this->marble->id,
            'origin' => 'Italy',
            'description' => 'Purple veins.',
            'variants' => [['size_id' => $this->size->id, 'thickness_id' => $this->thin->id]],
            'photos' => [UploadedFile::fake()->image('viola.jpg')],
            ...$changes,
        ];
    };
    // A stone or table on the website without stock, as the first catalog brought them, saved in its Edit window.
    $this->product = function (array $data, ProductType $type = ProductType::Stone): TestResponse {
        $product = Product::create(['type' => $type, 'name' => $data['name'], 'slug' => Str::slug($data['name']), 'brand_id' => $data['brand_id']]);
        $type === ProductType::Stone
            ? $product->stone()->create(['stone_type_id' => $data['stone_type_id'], 'origin' => $data['origin']])
            : $product->furniture()->create(['furniture_type_id' => $data['furniture_type_id']]);

        return $this->post(route('admin.catalog.products.update', $product), $data);
    };
});

test('only someone who manages the catalog opens the pages and saves', function () {
    foreach (['brands', 'products', 'services', 'projects'] as $page) {
        $this->get(route("admin.catalog.{$page}"))->assertOk()->assertInertia(fn (Assert $inertia) => $inertia->component("admin/catalog/{$page}"));
    }

    $this->actingAs(staff(Role::Marketing));

    foreach (['brands', 'products', 'services', 'projects'] as $page) {
        $this->get(route("admin.catalog.{$page}"))->assertForbidden();
    }

    ($this->product)(($this->stone)(['variants' => [['price' => '1500', 'unit' => 'sqm']]]))->assertForbidden();
    $this->patch(route('admin.catalog.brands.switch', $this->brand), ['on' => false])->assertForbidden();
    expect(ProductPrice::query()->count())->toBe(0)->and($this->brand->refresh()->is_active)->toBeTrue();
});

test('a stone is saved with its size rows, and its slug stays', function () {
    ($this->product)(($this->stone)())->assertSessionHasNoErrors();

    $product = Product::query()->with('stone', 'variants', 'images')->sole();
    expect($product->type)->toBe(ProductType::Stone)
        ->and($product->slug)->toBe('calacatta-viola')
        ->and($product->stone->origin)->toBe('Italy')
        ->and($product->variants)->toHaveCount(1)
        ->and($product->images)->toHaveCount(1)
        ->and(AuditLog::query()->where('event', 'catalog.updated')->where('subject_id', $product->id)->exists())->toBeTrue();

    $other = Product::create(['type' => ProductType::Stone, 'name' => 'Verde Alpi', 'slug' => 'verde-alpi', 'brand_id' => $this->brand->id]);
    $other->stone()->create(['stone_type_id' => $this->marble->id, 'origin' => 'Italy']);
    $this->post(route('admin.catalog.products.update', $other), ($this->stone)(['name' => 'calacatta viola']))->assertSessionHasErrors('name');

    $variant = $product->variants->first();
    $this->post(route('admin.catalog.products.update', $product), ($this->stone)([
        'name' => 'Calacatta Viola Marble',
        'photos' => [], 'keep' => $product->images()->pluck('file_id')->all(),
        'variants' => [
            ['id' => $variant->id, 'size_id' => $this->size->id, 'thickness_id' => $this->thick->id],
            ['size_id' => $this->size->id, 'thickness_id' => $this->thin->id],
        ],
    ]))->assertSessionHasNoErrors();

    $product->refresh()->load('variants');
    expect($product->slug)->toBe('calacatta-viola')
        ->and($product->name)->toBe('Calacatta Viola Marble')
        // Changed in place, so what points at it keeps pointing at it.
        ->and($product->variants->first()->id)->toBe($variant->id)
        ->and($product->variants->first()->thickness_id)->toBe($this->thick->id)
        ->and($product->variants)->toHaveCount(2);
});

test('the price of a size row is saved with the stone, and a changed one keeps the older row', function () {
    $this->travelTo('2026-12-10 12:00');
    $row = ['size_id' => $this->size->id, 'thickness_id' => $this->thin->id];
    ($this->product)(($this->stone)(['variants' => [[...$row, 'price' => '1500', 'unit' => 'sqm']]]))->assertSessionHasNoErrors();
    $product = Product::query()->sole();
    $variant = $product->variants()->sole();
    $save = fn (string $price, string $unit = 'sqm') => $this->post(route('admin.catalog.products.update', $product), ($this->stone)([
        'photos' => [], 'keep' => $product->images()->pluck('file_id')->all(), 'variants' => [[...$row, 'id' => $variant->id, 'price' => $price, 'unit' => $unit]],
    ]));
    $prices = fn (): array => $variant->prices()->orderBy('id')->get()->map(fn (ProductPrice $price): string => "{$price->price} {$price->unit->value} {$price->effective_from->format('Y-m-d')}")->all();
    expect($prices())->toBe(['1500.00 sqm 2026-12-10']);

    // The same day, it is a correction.
    $save('1550')->assertSessionHasNoErrors();
    expect($prices())->toBe(['1550.00 sqm 2026-12-10']);

    $this->travelTo('2026-12-20 12:00');
    $save('1550');
    expect($prices())->toBe(['1550.00 sqm 2026-12-10']);

    $save('1650.50')->assertSessionHasNoErrors();
    $save('900', 'pc')->assertSessionHasNoErrors();
    $save('1650.50')->assertSessionHasNoErrors();
    expect($prices())->toBe(['1550.00 sqm 2026-12-10', '1650.50 sqm 2026-12-20'])
        ->and(AuditLog::query()->where('event', 'price.added')->count())->toBe(5);

    $this->get(route('admin.catalog.products'))->assertInertia(fn (Assert $page) => $page
        ->has('choices.units', 4)
        ->where('products.0.price', '₱1,650.50 per sqm')
        ->where('products.0.values.variants.0.price', '1650.50')
        ->where('products.0.values.variants.0.unit', 'sqm')
        ->where('products.0.values.price', ''));

    $save('0')->assertSessionHasErrors('variants.0.price');
    $save('10.555')->assertSessionHasErrors('variants.0.price');
    $save('10', '')->assertSessionHasErrors('variants.0.unit');

    // An emptied price takes it off.
    $save('')->assertSessionHasNoErrors();
    expect($prices())->toBe([])->and(AuditLog::query()->where('event', 'price.removed')->count())->toBe(1);
    $this->get(route('admin.catalog.products'))->assertInertia(fn (Assert $page) => $page
        ->where('products.0.price', null)->where('products.0.values.variants.0.price', '')->where('products.0.values.variants.0.unit', 'sqm'));
});

test('a stone whose sizes differ in price shows the lowest', function () {
    ($this->product)(($this->stone)(['variants' => [
        ['size_id' => $this->size->id, 'thickness_id' => $this->thick->id, 'price' => '1500', 'unit' => 'sqm'],
        ['size_id' => $this->size->id, 'thickness_id' => $this->thin->id, 'price' => '1200', 'unit' => 'sqm'],
    ]]))->assertSessionHasNoErrors();

    $this->get(route('admin.catalog.products'))->assertInertia(fn (Assert $page) => $page->where('products.0.price', 'From ₱1,200.00 per sqm'));
});

test('a size row taken off goes with its prices, unless stock is kept in it', function () {
    ($this->product)(($this->stone)(['variants' => [
        ['size_id' => $this->size->id, 'thickness_id' => $this->thin->id, 'price' => '1500', 'unit' => 'sqm'],
        ['size_id' => $this->size->id, 'thickness_id' => $this->thick->id, 'price' => '1800', 'unit' => 'sqm'],
    ]]))->assertSessionHasNoErrors();
    $product = Product::query()->sole();
    $stocked = $product->variants()->get()->last();
    StockItem::create(['product_id' => $product->id, 'product_variant_id' => $stocked->id, 'label' => 'A1']);

    $this->post(route('admin.catalog.products.update', $product), ($this->stone)(['photos' => [], 'keep' => $product->images()->pluck('file_id')->all(), 'variants' => []]))->assertSessionHasNoErrors();

    expect($product->variants()->pluck('id')->all())->toBe([$stocked->id])
        ->and(ProductPrice::query()->pluck('product_variant_id')->all())->toBe([$stocked->id]);
});

test('a product in use cannot be archived; one that only has a price can', function () {
    ($this->product)(($this->stone)(['variants' => [
        ['size_id' => $this->size->id, 'thickness_id' => $this->thin->id, 'price' => '1000', 'unit' => 'pc'],
    ]]))->assertSessionHasNoErrors();
    $product = Product::query()->sole();
    $stock = StockItem::create(['product_id' => $product->id, 'label' => 'A1']);

    $this->get(route('admin.catalog.products'))->assertInertia(fn (Assert $page) => $page->where('products.0.busy', 'It is in stock'));
    $this->delete(route('admin.catalog.products.archive', $product))->assertRedirect();
    expect($product->refresh()->archived_at)->toBeNull();

    $stock->delete();
    $this->delete(route('admin.catalog.products.archive', $product))->assertRedirect();
    expect($product->refresh()->archived_at)->not->toBeNull()
        ->and(ProductPrice::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('event', 'catalog.archived')->where('subject_id', $product->id)->exists())->toBeTrue();

    $this->get(route('admin.catalog.products'))->assertInertia(fn (Assert $page) => $page->has('products', 0));
    $this->get(route('stones.show', $product->slug))->assertNotFound();

    // It shows only under its own status, and can no longer be changed.
    $this->get(route('admin.catalog.products', ['status' => 'archived']))->assertInertia(fn (Assert $page) => $page
        ->has('products', 1)
        ->where('products.0.archived', LocalTime::from($product->archived_at)->format('M j, Y'))
        ->where('products.0.archived_by', 'Nina Valdez')
        ->where('products.0.values.name', $product->name));
    $this->post(route('admin.catalog.products.update', $product), ($this->stone)())->assertNotFound();
    $this->patch(route('admin.catalog.products.switch', $product), ['on' => true])->assertNotFound();
});

test('the type of a stone cannot change to one that does not come in the finish of a piece', function () {
    ($this->product)(($this->stone)())->assertSessionHasNoErrors();
    $product = Product::query()->sole();
    [$polished, $honed] = [Finish::create(['name' => 'Polished']), Finish::create(['name' => 'Honed'])];
    $granite = StoneType::create(['slug' => 'granite', 'name' => 'Granite', 'description' => 'Speckled.']);
    $granite->finishes()->attach($honed->id, ['sort_order' => 0]);
    $piece = app(StockService::class)->addPiece($product, $this->admin, ['width' => '3.20', 'length' => '1.60', 'thickness' => '20', 'finish_id' => $polished->id]);
    $save = fn () => $this->post(route('admin.catalog.products.update', $product), ($this->stone)(['photos' => [], 'keep' => $product->images()->pluck('file_id')->all(), 'stone_type_id' => $granite->id]));

    $save()->assertSessionHasErrors('stone_type_id');
    expect($product->stone()->sole()->stone_type_id)->toBe($this->marble->id);

    $piece->update(['finish_id' => $honed->id]);
    $save()->assertSessionHasNoErrors();
    expect($product->stone()->sole()->stone_type_id)->toBe($granite->id);
});

test('the inventory lists stones, furniture and materials with their stock', function () {
    $stock = app(StockService::class);
    $stone = Product::create(['type' => ProductType::Stone, 'name' => 'Verde Alpi', 'slug' => 'verde-alpi', 'brand_id' => $this->brand->id]);
    $stone->stone()->create(['stone_type_id' => $this->marble->id, 'origin' => 'Italy']);
    $stock->addPiece($stone, $this->admin, ['width' => '3.20', 'length' => '1.60', 'thickness' => '20']);
    $stock->addPiece($stone, $this->admin, ['width' => '2.00', 'length' => '1.60', 'thickness' => '20']);
    $table = Product::create(['type' => ProductType::Furniture, 'name' => 'Oval table', 'slug' => 'oval-table', 'brand_id' => $this->brand->id, 'is_active' => false]);
    $table->furniture()->create(['furniture_type_id' => FurnitureType::create(['slug' => 'tables', 'name' => 'Tables'])->id]);
    // The Administrator adds and changes materials through Supply's own routes.
    $this->post(route('supply.inventory.materials.store'), ['name' => 'Grout', 'low_stock_level' => '5', 'quantity' => '3'])->assertSessionHasNoErrors();
    $grout = Product::query()->where('name', 'Grout')->sole();
    $find = fn (array $filters, array $names) => $this->get(route('admin.catalog.products', $filters))
        ->assertInertia(fn (Assert $page) => $page->where('products', fn ($rows) => collect($rows)->pluck('name')->all() === $names));

    $this->get(route('admin.catalog.products'))->assertInertia(fn (Assert $page) => $page
        ->where('can_stock', true)
        ->where('products.0.archived', null)
        ->has('stock_choices.materials', 1)
        ->where('products.0.name', 'Grout')
        ->where('products.0.kind', 'supply')
        ->where('products.0.kind_label', 'Material')
        ->where('products.0.detail', null)
        ->where('products.0.price', null)
        ->where('products.0.values', null)
        ->where('products.0.stock_label', '3')
        ->where('products.0.stock.states.0.label', 'Low stock')
        ->where('products.1.detail', 'Tables')
        ->where('products.1.stock', null)
        ->where('products.1.stock_label', 'None')
        ->where('products.2.detail', 'Marble')
        ->where('products.2.stock_label', '2 slabs')
        // Its pieces differ in size, so only they say it.
        ->where('products.2.stock.details', 'Not finished yet')
        ->has('products.2.stock.pieces', 2));

    $find(['kind' => 'supply'], ['Grout']);
    $find(['kind' => 'stone'], ['Verde Alpi']);
    $find(['status' => 'low'], ['Grout']);
    $find(['status' => 'inactive'], ['Oval table']);
    $find(['brand' => $this->brand->id, 'q' => 'oval'], ['Oval table']);

    $this->patch(route('supply.supplies.update', $grout), ['low_stock_level' => '2'])->assertSessionHasNoErrors();
    $find(['status' => 'low'], []);
});

test('the inventory takes the same number of queries for more rows', function () {
    $add = function (int $number): void {
        $stone = Product::create(['type' => ProductType::Stone, 'name' => "Stone {$number}", 'slug' => "stone-{$number}", 'brand_id' => $this->brand->id]);
        $stone->stone()->create(['stone_type_id' => $this->marble->id, 'origin' => 'Italy']);
        $variant = $stone->variants()->create(['size_id' => $this->size->id, 'thickness_id' => $this->thin->id, 'position' => 0]);
        $variant->prices()->create(['unit' => 'sqm', 'price' => 1000, 'effective_from' => '2026-01-01']);
        app(StockService::class)->addPiece($stone, $this->admin, ['width' => '3.20', 'length' => '1.60', 'thickness' => '20']);
    };
    $queries = function (): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get(route('admin.catalog.products'))->assertOk();

        return count(DB::getQueryLog());
    };
    $add(1);
    $queries();
    $few = $queries();
    array_map($add, range(2, 9));

    expect($queries())->toBeLessThanOrEqual($few);
});

test('the price of furniture is saved with it, and it shows no size', function () {
    $type = FurnitureType::create(['slug' => 'dining-tables', 'name' => 'Dining Tables']);
    $table = [
        'name' => 'Oval dining table', 'brand_id' => $this->brand->id,
        'furniture_type_id' => $type->id, 'price' => '45000', 'unit' => 'pc', 'photos' => [UploadedFile::fake()->image('table.jpg')],
    ];

    ($this->product)($table, ProductType::Furniture)->assertSessionHasNoErrors();

    $product = Product::query()->sole();
    $variant = $product->variants()->sole();
    $this->post(route('admin.catalog.products.update', $product), [...$table, 'unit' => ''])->assertSessionHasErrors('unit');
    expect($variant->size_id)->toBeNull()->and(PriceList::text(PriceList::current($variant->prices)))->toBe('₱45,000.00 per piece');

    $this->get(route('admin.catalog.products'))->assertInertia(fn (Assert $page) => $page
        ->where('products.0.price', '₱45,000.00 per piece')
        ->where('products.0.detail', 'Dining Tables')
        ->where('products.0.prices', [['Price', '₱45,000.00 per piece'], ['Price since', LocalTime::now()->format('M j, Y')]])
        ->has('products.0.price_history', 1)
        ->where('products.0.values.variants', [])
        ->where('products.0.values.price', '45000.00')
        ->where('products.0.values.unit', 'pc'));
    $this->get(route('furniture.show', $product->slug))->assertOk();

    // Only its price changes.
    $this->post(route('admin.catalog.products.update', $product), [...$table, 'price' => '48000', 'photos' => [], 'keep' => $product->images()->pluck('file_id')->all()])->assertSessionHasNoErrors();
    expect($product->variants()->count())->toBe(1)
        ->and($variant->prices()->sole()->price)->toBe('48000.00')
        ->and(AuditLog::query()->where('event', 'catalog.updated')->latest('id')->first()->values->firstWhere('field', 'price')->new_value)->toBe('₱48,000.00 per piece');
});

test('a brand is added, switched off, and kept while products use it', function () {
    $this->post(route('admin.catalog.brands.store'), [
        'name' => 'Ascale', 'logo' => UploadedFile::fake()->image('ascale.png'), 'is_active' => true,
        'facts' => [['label' => 'Founded', 'value' => '1967']], 'makes' => ['Kitchens'],
        'socials' => [['platform' => 'instagram', 'url' => 'https://instagram.com/ascale']],
    ])->assertSessionHasNoErrors();

    $brand = Brand::query()->where('name', 'Ascale')->sole();
    expect($brand->slug)->toBe('ascale')->and($brand->facts)->toHaveCount(1)->and($brand->socials)->toHaveCount(1);

    $this->post(route('admin.catalog.brands.store'), ['name' => 'ASCALE', 'logo' => UploadedFile::fake()->image('a.png'), 'is_active' => true])->assertSessionHasErrors('name');

    $this->patch(route('admin.catalog.brands.switch', $brand), ['on' => false])->assertRedirect();
    expect($brand->refresh()->is_active)->toBeFalse()
        ->and(AuditLog::query()->where('event', 'catalog.switched')->where('subject_id', $brand->id)->exists())->toBeTrue();

    ($this->product)(($this->stone)(['brand_id' => $brand->id]))->assertSessionHasNoErrors();
    $this->delete(route('admin.catalog.brands.archive', $brand))->assertRedirect();
    expect($brand->refresh()->archived_at)->toBeNull();
});

test('a service that needs stones has a stone type, and an application does not ask which application', function () {
    $type = ServiceType::create(['slug' => 'slabs', 'name' => 'Slabs']);
    $service = [
        'name' => 'Kitchen counters', 'service_type_id' => $type->id, 'description' => 'Counters cut to size.',
        'features' => ['Templating'], 'requires_stones' => true, 'stone_types' => [],
        'fulfillment' => Fulfillment::Installed->value, 'asks_property_type' => true, 'offers_backlit' => false,
        'is_application' => false, 'has_applications' => false, 'is_active' => true,
    ];

    $this->post(route('admin.catalog.services.store'), $service)->assertSessionHasErrors('stone_types');
    $this->post(route('admin.catalog.services.store'), [...$service, 'stone_types' => [$this->marble->id], 'is_application' => true, 'has_applications' => true])->assertSessionHasErrors('has_applications');
    $this->post(route('admin.catalog.services.store'), [...$service, 'stone_types' => [$this->marble->id]])->assertSessionHasNoErrors();

    $saved = Service::query()->with('stoneTypes', 'features')->sole();
    expect($saved->slug)->toBe('kitchen-counters')->and($saved->stoneTypes->modelKeys())->toBe([$this->marble->id])->and($saved->features)->toHaveCount(1);

    $this->patch(route('admin.catalog.services.switch', $saved), ['on' => false])->assertRedirect();
    expect($saved->refresh()->is_active)->toBeFalse();

    // Its price is on the same form, and does not keep it from being archived.
    $priced = [...$service, 'stone_types' => [$this->marble->id], 'price' => '2500.50', 'unit' => 'lm'];
    $this->post(route('admin.catalog.services.update', $saved), [...$priced, 'unit' => ''])->assertSessionHasErrors('unit');
    $this->post(route('admin.catalog.services.update', $saved), $priced)->assertSessionHasNoErrors();
    $this->get(route('admin.catalog.services'))->assertInertia(fn (Assert $page) => $page
        ->has('units', 4)
        ->where('services.0.price', '₱2,500.50 per linear metre')
        ->where('services.0.values.price', '2500.50')
        ->where('services.0.values.unit', 'lm'));

    $this->delete(route('admin.catalog.services.archive', $saved))->assertRedirect();
    expect($saved->refresh()->archived_at)->not->toBeNull()->and($saved->prices()->count())->toBe(1);
    $this->get(route('admin.catalog.services'))->assertInertia(fn (Assert $page) => $page->has('services', 0));
    $this->get(route('admin.catalog.services', ['status' => 'archived']))->assertInertia(fn (Assert $page) => $page
        ->has('services', 1)->where('services.0.archived', LocalTime::from($saved->archived_at)->format('M j, Y')));
    $this->patch(route('admin.catalog.services.switch', $saved), ['on' => true])->assertNotFound();
});

test('a finished project is added, published and archived', function () {
    $this->post(route('admin.catalog.projects.store'), [
        'name' => 'Backlit onyx reception', 'location' => 'Makati', 'completed_year' => 2025, 'overview' => 'A glowing counter.',
        'photos' => [UploadedFile::fake()->image('cover.jpg')], 'new_categories' => ['Reception counters'], 'is_published' => false,
    ])->assertSessionHasNoErrors();

    $project = FinishedProject::query()->with('categories')->sole();
    expect($project->slug)->toBe('backlit-onyx-reception')->and($project->published_at)->toBeNull()->and($project->categories)->toHaveCount(1);

    $this->patch(route('admin.catalog.projects.switch', $project), ['on' => true])->assertRedirect();
    expect($project->refresh()->published_at)->not->toBeNull();

    $this->delete(route('admin.catalog.projects.archive', $project))->assertRedirect();
    expect($project->refresh())->archived_at->not->toBeNull()->published_at->toBeNull();
});

test('one photo of a project is its cover, and the others keep their order', function () {
    $photo = fn (string $name): UploadedFile => UploadedFile::fake()->image($name);
    $details = ['name' => 'Backlit onyx reception', 'location' => 'Makati', 'completed_year' => 2025, 'overview' => 'A glowing counter.', 'is_published' => true];
    $add = fn (array $photos) => $this->post(route('admin.catalog.projects.store'), [...$details, ...$photos]);
    $add([])->assertSessionHasErrors(['photos' => 'Add at least 1 photo.']);
    $add(['photos' => [$photo('a.jpg'), $photo('b.jpg'), $photo('c.webp')], 'main' => 'n1'])->assertSessionHasNoErrors();

    $project = FinishedProject::query()->sole();
    $names = fn (): array => $project->refresh()->photos()->pluck('original_name')->all();
    $id = fn (string $name): int => File::query()->where('original_name', $name)->sole()->id;
    $save = fn (array $photos) => $this->post(route('admin.catalog.projects.update', $project), [...$details, 'photos' => [], ...$photos]);
    expect($names())->toBe(['b.jpg', 'a.jpg', 'c.webp']);
    [$a, $b, $c] = [$id('a.jpg'), $id('b.jpg'), $id('c.webp')];

    // Saving the same photos leaves their rows and the log alone.
    $rows = $project->images()->pluck('id')->all();
    $save(['keep' => [$b, $a, $c], 'main' => "k{$b}"])->assertSessionHasNoErrors();
    expect($project->images()->pluck('id')->all())->toBe($rows)
        ->and(AuditLog::query()->where('event', 'catalog.updated')->exists())->toBeFalse();

    // The old cover stays as an ordinary photo.
    $save(['keep' => [$b, $a, $c], 'main' => "k{$c}"])->assertSessionHasNoErrors();
    expect($names())->toBe(['c.webp', 'b.jpg', 'a.jpg']);

    // A new one can be the cover.
    $save(['keep' => [$c, $b, $a], 'photos' => [$photo('d.jpg'), $photo('e.jpg')], 'main' => 'n1'])->assertSessionHasNoErrors();
    expect($names())->toBe(['e.jpg', 'c.webp', 'b.jpg', 'a.jpg', 'd.jpg']);

    // Without the cover, the next one is the cover.
    $save(['keep' => [$c, $a]])->assertSessionHasNoErrors();
    expect($names())->toBe(['c.webp', 'a.jpg']);

    // Not a photo of this project, one it no longer has, and none at all.
    $save(['keep' => [$c, $this->logo->id]])->assertSessionHasErrors('photos');
    $save(['keep' => [$c, $b]])->assertSessionHasErrors('photos');
    $save(['keep' => [$c], 'main' => "k{$a}"])->assertSessionHasErrors('main');
    $save(['keep' => []])->assertSessionHasErrors(['photos' => 'Add at least 1 photo.']);
    expect($names())->toBe(['c.webp', 'a.jpg']);
});

test('a project whose photos hold its cover too shows it once, and keeps all its 31 photos', function () {
    $files = collect(range(0, 30))->map(fn (int $number): File => File::create(['disk' => 'public', 'path' => "projects/{$number}.jpg", 'original_name' => "{$number}.jpg", 'mime_type' => 'image/jpeg', 'size_bytes' => 10]));
    $project = FinishedProject::create(['slug' => 'lobby', 'name' => 'Lobby', 'location' => 'Makati', 'completed_year' => 2025, 'overview' => 'Marble.', 'cover_file_id' => $files[0]->id, 'published_at' => now()->subDay()]);
    $files->each(fn (File $file, int $position) => $project->images()->create(['file_id' => $file->id, 'position' => $position]));
    $save = fn (array $photos) => $this->post(route('admin.catalog.projects.update', $project), ['name' => 'Lobby', 'location' => 'Makati', 'completed_year' => 2025, 'overview' => 'Marble.', 'is_published' => true, ...$photos]);

    $this->get(route('admin.catalog.projects'))->assertInertia(fn (Assert $page) => $page
        ->has('projects.0.photos', 31)->where('projects.0.photos.0.id', $files[0]->id));
    $this->get(route('projects.show', $project->slug))->assertInertia(fn (Assert $page) => $page
        ->has('project.images', 30)->where('project.images.0', $files[1]->url()));

    $save(['keep' => $files->pluck('id')->all(), 'photos' => [UploadedFile::fake()->image('more.jpg')]])->assertSessionHasErrors(['photos' => 'Add up to 31 photos.']);
    $save(['keep' => $files->pluck('id')->all(), 'main' => "k{$files[30]->id}"])->assertSessionHasNoErrors();
    expect($project->refresh()->cover_file_id)->toBe($files[30]->id)
        ->and($project->images()->pluck('file_id')->all())->toBe($files->take(30)->pluck('id')->all());
});

test('one photo of a stone is its cover, and only its own photos can be kept', function () {
    ($this->product)(($this->stone)([
        'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')], 'main' => 'n1',
    ]))->assertSessionHasNoErrors();

    $product = Product::query()->sole();
    $files = fn (): array => $product->images()->pluck('file_id')->all();
    $save = fn (array $photos) => $this->post(route('admin.catalog.products.update', $product), ($this->stone)(['photos' => [], ...$photos]));
    $save(['keep' => []])->assertSessionHasErrors(['photos' => 'Add at least 1 photo.']);
    [$b, $a] = $files();
    expect(File::query()->findOrFail($b)->original_name)->toBe('b.jpg');
    $this->get(route('admin.catalog.products'))->assertInertia(fn (Assert $page) => $page
        ->where('products.0.photos.0.id', $b)->where('products.0.photos.1.id', $a));

    $rows = $product->images()->pluck('id')->all();
    $save(['keep' => [$b, $a], 'main' => "k{$b}"])->assertSessionHasNoErrors();
    expect($product->images()->pluck('id')->all())->toBe($rows);

    $save(['keep' => [$b, $a], 'main' => "k{$a}"])->assertSessionHasNoErrors();
    expect($files())->toBe([$a, $b]);

    $save(['keep' => [$b]])->assertSessionHasNoErrors();
    expect($files())->toBe([$b]);

    $save(['keep' => [$b, $this->logo->id]])->assertSessionHasErrors('photos');
    expect($files())->toBe([$b]);
});

test('the Administrator adds a new stone and returned furniture with their price', function () {
    Storage::fake('local');
    $cm = Size::create(['width' => 280, 'length' => 160, 'unit' => 'cm']);
    $stone = [
        'new' => '1', 'name' => 'Aurora Gold', 'stone_type_id' => $this->marble->id, 'brand_id' => $this->brand->id, 'origin' => 'Brazil',
        'width' => '2.8', 'length' => '1.6', 'thickness' => '18', 'finished' => '0', 'photos' => [UploadedFile::fake()->image('a.jpg')], 'price' => '1500', 'unit' => 'sqm',
    ];
    $this->post(route('supply.inventory.stones.store'), [...$stone, 'price' => '0'])->assertSessionHasErrors('price');
    $this->post(route('supply.inventory.stones.store'), [...$stone, 'unit' => ''])->assertSessionHasErrors('unit');
    expect(Product::query()->count())->toBe(0);
    $this->post(route('supply.inventory.stones.store'), $stone)->assertSessionHasNoErrors();

    // The price is on the size of the lists that the stone was added in.
    $variant = Product::query()->sole()->variants()->sole();
    expect([$variant->size_id, $variant->thickness_id])->toBe([$cm->id, $this->thin->id])
        ->and($variant->prices()->sole()->price)->toBe('1500.00')
        ->and(AuditLog::query()->where('event', 'price.added')->sole()->user_id)->toBe($this->admin->id);

    $table = [
        'name' => 'Duo Side Table', 'furniture_type_id' => FurnitureType::create(['slug' => 'side-tables', 'name' => 'Side Tables'])->id, 'condition' => 'good',
        'width' => '60', 'length' => '60', 'height' => '45', 'photos' => [UploadedFile::fake()->image('t.jpg')], 'price' => '8000', 'unit' => 'pc',
    ];
    $this->post(route('supply.inventory.furniture.store'), $table)->assertSessionHasNoErrors();
    $item = StockItem::query()->whereRelation('product', 'type', ProductType::Furniture)->sole();
    $price = fn (): ?string => PriceList::text(PriceList::current($item->product->variants()->sole()->prices()->get()));
    $save = fn (array $changes) => $this->post(route('supply.inventory.furniture.update', $item), [...$table, 'photos' => [], 'keep' => $item->photos()->pluck('id')->all(), ...$changes]);
    expect($price())->toBe('₱8,000.00 per piece');

    // A new price alone is a change.
    $save(['price' => '7500'])->assertSessionHasNoErrors();
    expect($price())->toBe('₱7,500.00 per piece');

    // Supply Operations never sees a price and cannot send one. Its own save keeps the one there is.
    $this->actingAs(staff(Role::SupplyOperations));
    $page = $this->get(route('supply.inventory'))->assertOk();
    expect(json_encode($page->viewData('page')['props']))->not->toContain('7500')->not->toContain('7,500')->not->toContain('1500')->not->toContain('1,500');
    $save(['price' => '1'])->assertSessionHasErrors('price');
    $this->post(route('supply.inventory.stones.store'), [...$stone, 'name' => 'Blue Onyx'])->assertSessionHasErrors('price');
    $save(['price' => ''])->assertSessionHasErrors('price');
    $this->post(route('supply.inventory.furniture.update', $item), [
        ...Arr::except($table, ['price', 'unit']), 'name' => 'Duo Table', 'photos' => [], 'keep' => $item->photos()->pluck('id')->all(),
    ])->assertSessionHasNoErrors();
    expect($item->product->refresh()->name)->toBe('Duo Table')->and($price())->toBe('₱7,500.00 per piece');
});

test('a size that is switched off stays on a stone that has it, and is not offered to another', function () {
    ($this->product)(($this->stone)())->assertSessionHasNoErrors();
    $product = Product::query()->sole();
    $row = ['size_id' => $this->size->id, 'thickness_id' => $this->thin->id];
    $save = fn (Product $stone, array $rows) => $this->post(route('admin.catalog.products.update', $stone), ($this->stone)(['name' => $stone->name, 'variants' => $rows]));
    $this->size->update(['is_active' => false]);

    $save($product, [['id' => $product->variants()->sole()->id, ...$row]])->assertSessionHasNoErrors();
    $other = Product::create(['type' => ProductType::Stone, 'name' => 'Verde Alpi', 'slug' => 'verde-alpi', 'brand_id' => $this->brand->id]);
    $other->stone()->create(['stone_type_id' => $this->marble->id, 'origin' => 'Italy']);
    $save($other, [$row])->assertSessionHasErrors('variants.0.size_id');
    $this->get(route('admin.catalog.products'))->assertInertia(fn (Assert $page) => $page->where('choices.sizes.0.off', true));
});

test('a stone hidden from the website stays hidden when it is edited', function () {
    ($this->product)(($this->stone)())->assertSessionHasNoErrors();
    $product = Product::query()->sole();
    $this->patch(route('admin.catalog.products.switch', $product), ['on' => false])->assertRedirect();

    $this->post(route('admin.catalog.products.update', $product), ($this->stone)(['origin' => 'Greece']))->assertSessionHasNoErrors();
    expect($product->refresh()->is_active)->toBeFalse()->and($product->stone->origin)->toBe('Greece');
});

test('furniture made by Regray keeps its name beside a returned piece, but not beside another of its own', function () {
    $type = FurnitureType::create(['slug' => 'side-tables', 'name' => 'Side Tables']);
    $table = ['name' => 'Duo Table', 'brand_id' => $this->brand->id, 'furniture_type_id' => $type->id, 'photos' => [UploadedFile::fake()->image('t.jpg')]];
    ($this->product)($table, ProductType::Furniture)->assertSessionHasNoErrors();
    $duo = Product::query()->sole();
    $make = function (string $name, string $slug, bool $isFinished) use ($type): Product {
        $product = Product::create(['type' => ProductType::Furniture, 'name' => $name, 'slug' => $slug, 'brand_id' => $isFinished ? null : $this->brand->id]);
        $product->furniture()->create(['furniture_type_id' => $type->id, 'is_finished' => $isFinished]);

        return $product;
    };
    $make('duo table', 'duo-table-2', true);
    $oval = $make('Oval Table', 'oval-table', false);
    Product::create(['type' => ProductType::Stone, 'name' => 'Aurora', 'slug' => 'aurora', 'brand_id' => $this->brand->id]);
    $save = fn (Product $product, string $name) => $this->post(route('admin.catalog.products.update', $product), [...$table, 'name' => $name, 'photos' => [UploadedFile::fake()->image('t.jpg')]]);

    $save($duo, 'Duo Table')->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');
    $save($oval, 'Aurora')->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');
    $save($oval, 'DUO TABLE')->assertSessionHasErrors('name');
    expect($oval->refresh()->name)->toBe('Aurora');
});

test('furniture keeps an archived table shape, which is offered to no other', function () {
    $question = DetailField::create(['slug' => DetailField::TABLE_SHAPE, 'name' => 'Table shape', 'scope' => 'project', 'answer_type' => 'choice']);
    $round = DetailFieldOption::create(['detail_field_id' => $question->id, 'choice_id' => Choice::create(['slug' => 'round', 'name' => 'Round'])->id, 'sort_order' => 0]);
    $type = FurnitureType::create(['slug' => 'side-tables', 'name' => 'Side Tables']);
    $table = ['name' => 'Duo Table', 'brand_id' => $this->brand->id, 'furniture_type_id' => $type->id, 'table_shape_option_id' => $round->id, 'photos' => [UploadedFile::fake()->image('t.jpg')]];
    ($this->product)($table, ProductType::Furniture)->assertSessionHasNoErrors();
    $round->update(['archived_at' => now()]);

    $this->post(route('admin.catalog.products.update', Product::query()->sole()), [...$table, 'description' => 'A small table.', 'photos' => [UploadedFile::fake()->image('t.jpg')]])
        ->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');
    ($this->product)([...$table, 'name' => 'Oval Table'], ProductType::Furniture)->assertSessionHasErrors('table_shape_option_id');
    $this->get(route('admin.catalog.products'))->assertInertia(fn (Assert $page) => $page
        ->where('choices.shapes', [['value' => (string) $round->id, 'label' => 'Round', 'off' => true]]));
});

test('a returned piece the Administrator archives cannot be shown on the website again', function () {
    Storage::fake('local');
    $this->post(route('supply.inventory.furniture.store'), [
        'name' => 'Duo Side Table', 'furniture_type_id' => FurnitureType::create(['slug' => 'side-tables', 'name' => 'Side Tables'])->id, 'condition' => 'good',
        'width' => '60', 'length' => '60', 'height' => '45', 'photos' => [UploadedFile::fake()->image('t.jpg')],
    ])->assertSessionHasNoErrors();
    $item = StockItem::query()->sole();
    $show = fn (bool $on) => $this->patch(route('admin.catalog.products.switch', $item->product_id), ['on' => $on]);

    $show(false);
    $show(true)->assertInertiaFlash('toast.type', 'success');
    $this->post(route('supply.inventory.furniture.archive', $item))->assertInertiaFlash('toast.type', 'success');
    $show(true)->assertInertiaFlash('toast.type', 'error');
    expect($item->product->refresh()->is_active)->toBeFalse();
});
