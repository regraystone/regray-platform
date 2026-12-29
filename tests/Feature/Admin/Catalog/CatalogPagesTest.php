<?php

use App\Enums\Fulfillment;
use App\Enums\ProductType;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\File;
use App\Models\FinishedProject;
use App\Models\FurnitureType;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\Size;
use App\Models\StoneType;
use App\Models\Thickness;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
            'kind' => 'stone',
            'name' => 'Calacatta Viola',
            'brand_id' => $this->brand->id,
            'stone_type_id' => $this->marble->id,
            'origin' => 'Italy',
            'description' => 'Purple veins.',
            'variants' => [['size_id' => $this->size->id, 'thickness_id' => $this->thin->id]],
            'thumbnail' => UploadedFile::fake()->image('viola.jpg'),
            'is_active' => true,
            ...$changes,
        ];
    };
});

test('only someone who manages the catalog opens the pages and saves', function () {
    foreach (['brands', 'products', 'services', 'projects', 'checks'] as $page) {
        $this->get(route("admin.catalog.{$page}"))->assertOk()->assertInertia(fn (Assert $inertia) => $inertia->component("admin/catalog/{$page}"));
    }

    $this->actingAs(staff(Role::Marketing));

    foreach (['brands', 'products', 'services', 'projects', 'checks'] as $page) {
        $this->get(route("admin.catalog.{$page}"))->assertForbidden();
    }

    $this->post(route('admin.catalog.products.store'), ($this->stone)())->assertForbidden();
    $this->patch(route('admin.catalog.brands.switch', $this->brand), ['on' => false])->assertForbidden();
    expect(Product::query()->count())->toBe(0)->and($this->brand->refresh()->is_active)->toBeTrue();
});

test('a stone is added with its size rows, and its slug stays', function () {
    $this->post(route('admin.catalog.products.store'), ($this->stone)())->assertSessionHasNoErrors();

    $product = Product::query()->with('stone', 'variants', 'images')->sole();
    expect($product->type)->toBe(ProductType::Stone)
        ->and($product->slug)->toBe('calacatta-viola')
        ->and($product->stone->origin)->toBe('Italy')
        ->and($product->variants)->toHaveCount(1)
        ->and($product->images)->toHaveCount(1)
        ->and(AuditLog::query()->where('event', 'catalog.created')->where('subject_id', $product->id)->exists())->toBeTrue();

    $this->post(route('admin.catalog.products.store'), ($this->stone)(['name' => 'calacatta viola']))->assertSessionHasErrors('name');

    $variant = $product->variants->first();
    $this->post(route('admin.catalog.products.update', $product), ($this->stone)([
        'name' => 'Calacatta Viola Marble',
        'thumbnail' => null,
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

test('a size row with a price stays when it is taken off', function () {
    $this->post(route('admin.catalog.products.store'), ($this->stone)())->assertSessionHasNoErrors();
    $product = Product::query()->sole();
    $variant = $product->variants()->sole();
    ProductPrice::create(['product_variant_id' => $variant->id, 'unit' => 'pc', 'price' => 1000, 'effective_from' => now()->toDateString()]);

    $this->post(route('admin.catalog.products.update', $product), ($this->stone)(['thumbnail' => null, 'variants' => []]))->assertSessionHasNoErrors();

    expect($product->variants()->pluck('id')->all())->toBe([$variant->id]);
});

test('a product in use cannot be archived; an unused one can', function () {
    $this->post(route('admin.catalog.products.store'), ($this->stone)())->assertSessionHasNoErrors();
    $product = Product::query()->sole();
    ProductPrice::create(['product_variant_id' => $product->variants()->value('id'), 'unit' => 'pc', 'price' => 1000, 'effective_from' => now()->toDateString()]);

    $this->delete(route('admin.catalog.products.archive', $product))->assertRedirect();
    expect($product->refresh()->archived_at)->toBeNull();

    ProductPrice::query()->delete();
    $this->delete(route('admin.catalog.products.archive', $product))->assertRedirect();
    expect($product->refresh()->archived_at)->not->toBeNull()
        ->and(AuditLog::query()->where('event', 'catalog.archived')->where('subject_id', $product->id)->exists())->toBeTrue();

    $this->get(route('admin.catalog.products'))->assertInertia(fn (Assert $page) => $page->has('products', 0));
    $this->get(route('stones.show', $product->slug))->assertNotFound();
});

test('a new stone from Supply Operations is checked onto the website', function () {
    $product = Product::create(['type' => ProductType::Stone, 'name' => 'Verde Alpi', 'slug' => 'verde-alpi', 'brand_id' => $this->brand->id, 'is_active' => false, 'needs_check' => true]);
    $product->stone()->create(['stone_type_id' => $this->marble->id, 'origin' => 'Italy']);

    $this->get(route('admin.catalog.checks'))->assertInertia(fn (Assert $page) => $page->has('products', 1)->where('products.0.name', 'Verde Alpi'));
    $this->get(route('admin.catalog.products'))->assertInertia(fn (Assert $page) => $page->has('products', 0)->where('checks', 1));

    // Not on the website until it is checked, and its switch waits too.
    $this->patch(route('admin.catalog.products.switch', $product), ['on' => true])->assertRedirect();
    expect($product->refresh()->is_active)->toBeFalse();

    $this->post(route('admin.catalog.checks.check', $product))->assertRedirect();

    expect($product->refresh())->needs_check->toBeFalse()->is_active->toBeTrue()
        ->and(AuditLog::query()->where('event', 'catalog.checked')->where('subject_id', $product->id)->exists())->toBeTrue();
});

test('furniture made by Regray is added with its type', function () {
    $type = FurnitureType::create(['slug' => 'dining-tables', 'name' => 'Dining Tables']);

    $this->post(route('admin.catalog.products.store'), [
        'kind' => 'furniture', 'name' => 'Oval dining table', 'brand_id' => $this->brand->id,
        'furniture_type_id' => $type->id, 'thumbnail' => UploadedFile::fake()->image('table.jpg'), 'is_active' => true,
    ])->assertSessionHasNoErrors();

    $product = Product::query()->with('furniture')->sole();
    expect($product->type)->toBe(ProductType::Furniture)->and($product->furniture->is_finished)->toBeFalse();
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

    $this->post(route('admin.catalog.products.store'), ($this->stone)(['brand_id' => $brand->id]))->assertSessionHasNoErrors();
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
});

test('a finished project is added, published and archived', function () {
    $this->post(route('admin.catalog.projects.store'), [
        'name' => 'Backlit onyx reception', 'location' => 'Makati', 'completed_year' => 2025, 'overview' => 'A glowing counter.',
        'cover' => UploadedFile::fake()->image('cover.jpg'), 'new_categories' => ['Reception counters'], 'is_published' => false,
    ])->assertSessionHasNoErrors();

    $project = FinishedProject::query()->with('categories')->sole();
    expect($project->slug)->toBe('backlit-onyx-reception')->and($project->published_at)->toBeNull()->and($project->categories)->toHaveCount(1);

    $this->patch(route('admin.catalog.projects.switch', $project), ['on' => true])->assertRedirect();
    expect($project->refresh()->published_at)->not->toBeNull();

    $this->delete(route('admin.catalog.projects.archive', $project))->assertRedirect();
    expect($project->refresh())->archived_at->not->toBeNull()->published_at->toBeNull();
});
