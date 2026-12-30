<?php

use App\Enums\InquiryStatus;
use App\Enums\ProductType;
use App\Enums\QuotationResponseDecision;
use App\Enums\QuotationUnit;
use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Http\Presenters\InquiryForm;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\File;
use App\Models\Finish;
use App\Models\FurnitureType;
use App\Models\Inquiry;
use App\Models\InquiryItem;
use App\Models\Product;
use App\Models\Size;
use App\Models\StockItem;
use App\Models\StoneType;
use App\Models\Thickness;
use App\Models\User;
use App\Services\JobOrderService;
use App\Services\MaterialReleaseService;
use App\Services\OrderVerificationService;
use App\Services\PrivateFiles;
use App\Services\QuotationService;
use App\Services\StockPhotos;
use App\Services\StockService;
use App\Support\StockLevels;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->mario = staff(Role::SupplyOperations, 'Mario Pascual');
    $this->stock = app(StockService::class);

    $this->type = StoneType::query()->create(['slug' => 'marble-test', 'name' => 'Marble', 'description' => 'Veined.']);
    $this->polished = Finish::query()->create(['name' => 'Polished']);
    $this->honed = Finish::query()->create(['name' => 'Honed']);
    $this->flamed = Finish::query()->create(['name' => 'Flamed']);
    $this->type->finishes()->attach([$this->polished->id => ['sort_order' => 0], $this->honed->id => ['sort_order' => 1]]);
    $this->brand = Brand::query()->create(['slug' => 'regray', 'name' => 'Regray Stone', 'logo_file_id' => File::query()->create(['disk' => 'public', 'path' => 'logo.png', 'original_name' => 'logo.png', 'mime_type' => 'image/png', 'size_bytes' => 1])->id]);
    foreach ([['3.2', '1.6'], ['3.2', '1.7'], ['3.2', '1.5'], ['1.7', '3.3']] as [$width, $length]) {
        Size::query()->create(['width' => $width, 'length' => $length, 'unit' => 'm']);
    }
    Thickness::query()->create(['value' => '2', 'unit' => 'cm']);
    Thickness::query()->create(['value' => '30', 'unit' => 'mm']);
    $this->furnitureType = FurnitureType::query()->create(['slug' => 'side-tables', 'name' => 'Side Tables']);
    $this->calacatta = Product::query()->create(['type' => ProductType::Stone, 'name' => 'Calacatta', 'slug' => 'calacatta', 'brand_id' => $this->brand->id]);
    $this->calacatta->stone()->create(['stone_type_id' => $this->type->id, 'origin' => 'Italy']);

    $this->photo = fn (string $name = 'stone.jpg'): UploadedFile => UploadedFile::fake()->image($name);
    $this->form = fn (array $more = []): array => [
        'product_id' => $this->calacatta->id, 'width' => '3.2', 'length' => '1.6', 'thickness' => '20',
        'finished' => '1', 'finish_id' => $this->polished->id, 'photos' => [($this->photo)()], 'main' => 'n0', ...$more,
    ];
    $this->newStone = fn (array $more = []): array => ($this->form)([
        'product_id' => null, 'new' => '1', 'name' => 'Aurora Gold', 'stone_type_id' => $this->type->id, 'brand_id' => $this->brand->id, 'origin' => 'Brazil',
        'finished' => '0', 'finish_id' => null, ...$more,
    ]);
    $this->table = fn (array $more = []): array => [
        'name' => 'Duo Side Table', 'furniture_type_id' => $this->furnitureType->id, 'inquiry_id' => null, 'condition' => 'good', 'condition_note' => null,
        'width' => '60', 'length' => '60', 'height' => '45', 'description' => 'A marble top.', 'photos' => [($this->photo)(), ($this->photo)('side.jpg')], 'main' => 'n1', ...$more,
    ];
    $this->piece = fn (array $more = []): StockItem => $this->stock->addPiece($this->calacatta, $this->mario, ['width' => '3.20', 'length' => '1.60', 'thickness' => '20', ...$more]);

    $this->inquiry = qualifiedFor($this->paolo, 'Liza Santos');
    // The services above are seeded with the catalog's own photos, from the real disk.
    Storage::fake('public');
    $this->ask = fn (Product $product, array $more = [], ?Inquiry $inquiry = null): InquiryItem => InquiryItem::query()->create([
        'inquiry_project_id' => ($inquiry ?? $this->inquiry)->projects->first()->id, 'position' => 1, 'product_id' => $product->id, 'quantity' => 1, ...$more,
    ]);
    $this->line = fn (InquiryItem $item): array => ['inquiry_project_id' => $item->inquiry_project_id, 'inquiry_item_id' => $item->id, 'name' => $item->product->name, 'unit' => 'pc', 'quantity' => '1', 'unit_price' => '18000'];
    $this->pay = function (InquiryItem $item): void {
        acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($item)]]);
        paidBy($this->inquiry, staff(Role::Accounting, 'Carla Mendoza'));
        $this->inquiry->refresh();
    };
    $this->offers = fn (InquiryItem $item): array => StockService::candidates($item->refresh(), null, false)->keys()->all();
    $this->actingAs($this->mario);
});

test('a listed stone is added with the next number, and its label can be changed but not repeated', function () {
    $this->post(route('supply.inventory.stones.store'), ($this->form)())->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', 'Calacatta I was added.');
    $this->post(route('supply.inventory.stones.store'), ($this->form)(['label' => 'Calacatta III']))->assertSessionHasNoErrors();
    $this->post(route('supply.inventory.stones.store'), ($this->form)(['label' => 'calacatta i']))->assertSessionHasErrors(['label' => 'Another Calacatta is already called calacatta i.']);
    // The third would be III, which is taken.
    $this->post(route('supply.inventory.stones.store'), ($this->form)())->assertSessionHasNoErrors();

    expect(StockItem::query()->orderBy('id')->pluck('label', 'code')->all())->toBe(['CAL-0001' => 'Calacatta I', 'CAL-0002' => 'Calacatta III', 'CAL-0003' => 'Calacatta IV']);
    $this->get(route('supply.inventory'))->assertInertia(fn (Assert $page) => $page
        ->where('choices.stones.0.next_label', 'Calacatta V')
        ->where('choices.stones.0.next_code', 'CAL-0004')
        ->where('choices.stones.0.finishes', [['value' => (string) $this->polished->id, 'label' => 'Polished'], ['value' => (string) $this->honed->id, 'label' => 'Honed']]));
});

test('a stone needs its finish and photos', function () {
    $post = fn (array $more) => $this->post(route('supply.inventory.stones.store'), ($this->form)($more));

    $post(['finish_id' => null])->assertSessionHasErrors(['finish_id' => 'Choose the finish it came with.']);
    $post(['finish_id' => $this->flamed->id])->assertSessionHasErrors(['finish_id' => 'That finish is not one this stone type comes in.']);
    $post(['photos' => []])->assertSessionHasErrors(['photos' => 'Add at least 1 photo.']);
    $post(['photos' => array_map(fn (): UploadedFile => ($this->photo)(), range(1, 13))])->assertSessionHasErrors('photos');
    $post(['main' => 'n4'])->assertSessionHasErrors(['main' => 'Choose the main photo.']);
    $post(['photos' => [UploadedFile::fake()->create('stone.svg', 10, 'image/svg+xml')]])->assertSessionHasErrors('photos.0');

    expect(StockItem::query()->count())->toBe(0);
});

test('a stone takes its size and thickness from the lists, whatever unit they are in', function () {
    Size::query()->create(['width' => '320', 'length' => '160', 'unit' => 'cm']);
    Size::query()->create(['width' => '63', 'length' => '126', 'unit' => 'in']);
    Size::query()->create(['width' => '5', 'length' => '5', 'unit' => 'm', 'archived_at' => now()]);
    // In the wrong unit, so too big for a slab.
    Size::query()->create(['width' => '320', 'length' => '160', 'unit' => 'm']);
    Thickness::query()->create(['value' => '1.25', 'unit' => 'in']);

    $this->actingAs($this->mario)->get(route('supply.inventory'))->assertInertia(fn (Assert $page) => $page
        // 320 x 160 cm and 3.2 x 1.6 m are one choice.
        ->where('choices.sizes', fn (Collection $sizes): bool => $sizes->where('value', '3.2x1.6')->count() === 1
            && $sizes->contains(['value' => '1.6x3.2', 'label' => '63 x 126 in'])
            && ! $sizes->contains('value', '5x5') && ! $sizes->contains('value', '320x160'))
        ->where('choices.thicknesses', fn (Collection $all): bool => $all->contains(['value' => '31.8', 'label' => '1.25 in']) && $all->contains(['value' => '20', 'label' => '2 cm'])));

    $post = fn (array $more) => $this->post(route('supply.inventory.stones.store'), ($this->form)($more));
    $post(['width' => '3.11'])->assertSessionHasErrors(['width' => 'Choose a size from the list.']);
    $post(['width' => '5', 'length' => '5'])->assertSessionHasErrors('width');
    $post(['thickness' => '25'])->assertSessionHasErrors(['thickness' => 'Choose a thickness from the list.']);
    $post(['thickness' => '31.8'])->assertSessionHasNoErrors();
    expect(StockItem::query()->sole()->thickness)->toBe('31.8');
});

test('a stone whose size is not on the list keeps it when it is corrected', function () {
    $stone = ($this->piece)(['width' => '3.02', 'length' => '1.91', 'thickness' => '19']);
    $save = fn (array $more) => $this->actingAs($this->mario)->post(route('supply.inventory.details', $stone), [
        'label' => 'Calacatta Snow', 'width' => '3.02', 'length' => '1.91', 'thickness' => '19', 'finished' => '0', 'finish_id' => null, 'photos' => [($this->photo)()], 'main' => 'n0', ...$more,
    ]);

    $save(['width' => '3.03'])->assertSessionHasErrors('width');
    $save([])->assertSessionHasNoErrors();
    expect($stone->refresh()->only(['label', 'width', 'thickness']))->toBe(['label' => 'Calacatta Snow', 'width' => '3.02', 'thickness' => '19.0']);
});

test('photos that are too big together are refused', function () {
    $photos = fn (int $count): array => array_map(fn (): UploadedFile => ($this->photo)()->size(10_000), range(1, $count));
    $post = fn (int $count) => $this->post(route('supply.inventory.stones.store'), ($this->form)(['photos' => $photos($count)]));

    $post(7)->assertSessionHasErrors(['photos' => 'These photos are too big together. Add fewer, or smaller ones.']);
    $post(6)->assertSessionHasNoErrors();
    expect(StockItem::query()->count())->toBe(1)->and(6 * 10_000 * 1024)->toBeLessThan(StockPhotos::MOST_BYTES);
});

test('a new stone is on the website right away, and more of it can be added', function () {
    $this->post(route('supply.inventory.stones.store'), ($this->newStone)())->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', 'Aurora Gold I was added.');
    $aurora = Product::query()->where('name', 'Aurora Gold')->sole();
    $cover = $aurora->images()->sole()->file;

    expect($aurora->is_active)->toBeTrue()
        ->and($cover->disk)->toBe('public')
        ->and($cover->id)->not->toBe(StockItem::query()->sole()->photos()->sole()->file_id);
    Storage::disk('public')->assertExists($cover->path);
    $this->get(route('stones.show', $aurora))->assertOk();

    $this->post(route('supply.inventory.stones.store'), ($this->newStone)())->assertSessionHasErrors(['name' => 'Aurora Gold is already in the list.']);
    $this->post(route('supply.inventory.stones.store'), ($this->form)(['product_id' => $aurora->id]))->assertSessionHasNoErrors();
    expect(StockItem::query()->where('product_id', $aurora->id)->count())->toBe(2);

    // An archived one is not offered.
    $aurora->update(['archived_at' => now()]);
    $this->post(route('supply.inventory.stones.store'), ($this->form)(['product_id' => $aurora->id]))->assertSessionHasErrors('product_id');
});

test('the migration shows what waited for a check, but not a returned piece that was archived', function () {
    $this->post(route('supply.inventory.stones.store'), ($this->newStone)())->assertSessionHasNoErrors();
    $this->post(route('supply.inventory.furniture.store'), ($this->table)())->assertSessionHasNoErrors();
    $this->post(route('supply.inventory.furniture.store'), ($this->table)(['name' => 'Gone Table']))->assertSessionHasNoErrors();
    StockItem::query()->where('label', 'Gone Table')->sole()->update(['archived_at' => now()]);
    $this->calacatta->update(['is_active' => false]);

    $migration = require database_path('migrations/2026_12_29_000001_show_new_stock_without_a_check.php');
    $migration->down();
    DB::table('products')->whereIn('name', ['Aurora Gold', 'Duo Side Table', 'Gone Table'])->update(['needs_check' => true, 'is_active' => false]);
    $migration->up();

    expect(Product::query()->whereIn('name', ['Aurora Gold', 'Duo Side Table', 'Gone Table', 'Calacatta'])->where('is_active', true)->orderBy('name')->pluck('name')->all())
        ->toBe(['Aurora Gold', 'Duo Side Table']);
});

test('a new stone is offered on the inquiry form', function () {
    $this->post(route('supply.inventory.stones.store'), ($this->newStone)())->assertSessionHasNoErrors();
    $form = (new ReflectionClass(InquiryForm::class))->getMethods(ReflectionMethod::IS_STATIC);
    $options = collect($form)->first(fn (ReflectionMethod $method): bool => $method->getName() === 'options');

    expect(collect($options->invoke(null)['products'])->pluck('name')->sort()->values()->all())->toBe(['Aurora Gold', 'Calacatta']);
});

test('a stone’s details, photos and main photo can be corrected, and only Supply Operations opens them', function () {
    $this->post(route('supply.inventory.stones.store'), ($this->form)(['photos' => [($this->photo)('a.jpg'), ($this->photo)('b.jpg')], 'main' => 'n1']))->assertSessionHasNoErrors();
    $stone = StockItem::query()->sole();
    $names = fn (): array => $stone->photos()->with('file')->get()->pluck('file.original_name')->all();
    expect($names())->toBe(['b.jpg', 'a.jpg']);

    [$b, $a] = $stone->photos()->pluck('id')->all();
    $save = fn (array $more) => $this->post(route('supply.inventory.details', $stone), [
        'label' => 'Calacatta I', 'width' => '3.2', 'length' => '1.6', 'thickness' => '20', 'finished' => '1', 'finish_id' => $this->polished->id, ...$more,
    ]);

    $save(['keep' => [], 'photos' => []])->assertSessionHasErrors(['photos' => 'Add at least 1 photo.']);
    $save(['keep' => [$b, $a], 'main' => "k{$b}"])->assertInertiaFlash('toast.message', 'Nothing changed.');
    $save(['keep' => [$a], 'photos' => [($this->photo)('c.jpg')], 'main' => 'n0', 'label' => 'Calacatta Sunset', 'length' => '1.7', 'finished' => '0'])->assertSessionHasNoErrors();
    expect($names())->toBe(['c.jpg', 'a.jpg'])
        ->and($stone->refresh()->label)->toBe('Calacatta Sunset')
        ->and($stone->finish_id)->toBeNull();

    // A photo of another stone cannot be kept on this one.
    $other = ($this->piece)(['photos' => [($this->photo)()]]);
    $save(['keep' => [$other->photos()->sole()->id]])->assertSessionHasErrors('photos');

    $this->get(route('supply.inventory', ['search' => 'sunset']))->assertInertia(fn (Assert $page) => $page
        ->has('rows', 1)
        ->where('rows.0.pieces.0.history.0.title', 'Edited')
        ->where('rows.0.pieces.0.history.0.text', 'Label changed from Calacatta I to Calacatta Sunset. Size changed from 3.20 × 1.60 m, 20 mm to 3.20 × 1.70 m, 20 mm. Finish changed from Polished to Not finished yet. Photos changed.'));

    $url = PrivateFiles::link($stone->photos()->firstOrFail()->file);
    $this->get($url)->assertOk();
    $this->actingAs($this->paolo)->get($url)->assertForbidden();
});

test('an order gets a stone that is big enough either way round, of its finish or not finished yet', function () {
    $small = ($this->piece)(['length' => '1.50', 'finish_id' => $this->polished->id]);
    $raw = ($this->piece)(['length' => '1.60']);
    $big = ($this->piece)(['length' => '2.00', 'finish_id' => $this->polished->id]);
    $fits = ($this->piece)(['width' => '1.60', 'length' => '3.20', 'finish_id' => $this->polished->id]);
    $honed = ($this->piece)(['finish_id' => $this->honed->id]);
    $thick = ($this->piece)(['thickness' => '30', 'finish_id' => $this->polished->id]);
    $item = ($this->ask)($this->calacatta, ['width' => '320', 'length' => '160', 'size_unit' => 'cm', 'thickness' => '20', 'thickness_unit' => 'mm', 'finish_id' => $this->polished->id]);

    // The finish first, then the smallest, then one to be finished.
    expect(($this->offers)($item))->toBe([$fits->id, $big->id, $raw->id]);

    $item->update(['finish_id' => $this->honed->id]);
    expect(($this->offers)($item))->toBe([$honed->id, $raw->id]);

    $item->update(['finish_id' => $this->polished->id, 'width' => null, 'length' => null]);
    expect(($this->offers)($item))->toContain($small->id)->not->toContain($thick->id);
});

test('an order asked for in inches or millimetres gets the stone kept in metres', function () {
    $thin = ($this->piece)(['width' => '1.60', 'length' => '3.20', 'thickness' => '20']);
    $small = ($this->piece)(['width' => '1.50', 'length' => '3.00', 'thickness' => '31.8']);
    $right = ($this->piece)(['width' => '1.60', 'length' => '3.20', 'thickness' => '31.8']);
    $item = ($this->ask)($this->calacatta, ['width' => '63', 'length' => '126', 'size_unit' => 'in', 'thickness' => '1.25', 'thickness_unit' => 'in']);

    expect(StockService::candidates($item, null, false)->keys()->all())->toBe([$right->id]);
    $item->update(['width' => '1600', 'length' => '3200', 'size_unit' => 'mm']);
    expect(StockService::candidates($item->refresh(), null, false)->keys()->all())->toBe([$right->id]);
});

test('a stone that is too small is not held, and blocks the approval', function () {
    ($this->piece)(['length' => '1.50']);
    $item = ($this->ask)($this->calacatta, ['width' => '320', 'length' => '160', 'size_unit' => 'cm']);
    $quotation = offeredFor($this->inquiry, $this->paolo, ['items' => [($this->line)($item)]]);

    expect(fn () => app(QuotationService::class)->respond($quotation, $this->inquiry->client->user, QuotationResponseDecision::Approved))->toThrow('Calacatta is no longer in stock for this order.');
});

test('stones of the same size and finish are one row, and the filters find a row by any piece in it', function () {
    $first = ($this->piece)(['label' => 'Calacatta Snow']);
    ($this->piece)();
    ($this->piece)(['finish_id' => $this->polished->id]);
    $this->stock->damage($first, $this->mario, 1, 'Fell.');
    // One from before every stone was kept on its own.
    $counted = StockItem::query()->create(['product_id' => $this->calacatta->id, 'unit' => QuotationUnit::SquareMetre]);
    $this->stock->record($counted, StockMovementType::Received, 12.5, $this->mario, 'Received.');
    $grout = $this->stock->newSupply($this->mario, 'Grout', 5);
    $this->post(route('supply.inventory.materials.store'), ['product_id' => $grout->id, 'quantity' => '3'])->assertSessionHasNoErrors();
    $this->post(route('supply.inventory.materials.store'), ['name' => 'Sealer', 'low_stock_level' => '2', 'quantity' => '9'])->assertSessionHasNoErrors();
    $find = fn (array $filters, int $rows) => $this->get(route('supply.inventory', $filters))->assertInertia(fn (Assert $page) => $page->has('rows', $rows)->where('paging.total', $rows));

    $this->get(route('supply.inventory'))->assertInertia(fn (Assert $page) => $page
        ->component('supply/inventory')
        ->has('rows', 5)
        ->where('rows.0.code', 'CAL-0001, CAL-0002')
        ->where('rows.0.details', '3.20 × 1.60 m, 20 mm, Not finished yet')
        ->where('rows.0.in_stock', '1')
        ->where('rows.0.states', [['label' => 'Available', 'tone' => 'green'], ['label' => '1 damaged', 'tone' => 'rose']])
        ->has('rows.0.pieces', 2)
        ->where('rows.0.history', fn ($history) => collect($history)->contains('text', 'Calacatta Snow. Fell.'))
        ->where('rows.1.code', 'CAL-0003')
        ->where('rows.2.in_stock', '12.5 sqm')
        ->where('rows.2.pieces.0.can_edit', false)
        ->where('rows.3.states.0.label', 'Low stock'));

    $find(['search' => 'snow'], 1);
    $find(['search' => 'cal-0002'], 1);
    $find(['search' => '%'], 0);
    $find(['state' => 'damaged'], 1);
    $find(['state' => 'low'], 1);
    $find(['show' => 'materials'], 2);
    $find(['show' => 'stones', 'type' => $this->type->id], 3);
    $find(['show' => 'furniture'], 0);
});

test('the pages count rows, not pieces, and take the same number of queries', function () {
    $queries = function (): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get(route('supply.inventory'))->assertOk();

        return count(DB::getQueryLog());
    };
    ($this->piece)();
    ($this->piece)(['width' => '9']);
    $this->get(route('supply.inventory'));
    $few = $queries();

    foreach (range(1, 11) as $width) {
        ($this->piece)(['width' => "{$width}.50"]);
        ($this->piece)(['width' => "{$width}.50"]);
    }

    // Edits on every row of the page cost no more either.
    StockItem::query()->orderBy('id')->each(fn (StockItem $piece) => $this->stock->updateStone($piece, $this->mario, [
        'label' => "Stone {$piece->id}", 'width' => $piece->width, 'length' => $piece->length, 'thickness' => $piece->thickness, 'finish_id' => null,
        'photos' => [($this->photo)()], 'keep' => [], 'main' => null,
    ]));

    // Photos and edits load once for the whole page, a few queries in all.
    $many = $queries();
    StockItem::query()->orderBy('id')->each(fn (StockItem $piece) => $this->stock->updateStone($piece, $this->mario, [
        'label' => "Again {$piece->id}", 'width' => $piece->width, 'length' => $piece->length, 'thickness' => $piece->thickness, 'finish_id' => null,
        'photos' => [], 'keep' => $piece->photos()->pluck('id')->all(), 'main' => null,
    ]));
    expect($queries())->toBeLessThanOrEqual($many)->and($many)->toBeLessThanOrEqual($few + 5);
    $this->get(route('supply.inventory', ['page' => 2]))->assertInertia(fn (Assert $page) => $page->has('rows', 3)->where('paging.total', 13));
});

test('returned furniture is on the website right away, and is corrected and archived by Supply Operations', function () {
    $this->post(route('supply.inventory.furniture.store'), ($this->table)(['condition' => 'marks']))->assertSessionHasErrors(['condition_note' => 'Say what the marks are.']);
    $this->post(route('supply.inventory.furniture.store'), ($this->table)(['photos' => []]))->assertSessionHasErrors('photos');
    // An order that never got its materials has nothing to return.
    $this->post(route('supply.inventory.furniture.store'), ($this->table)(['inquiry_id' => $this->inquiry->id]))->assertSessionHasErrors('inquiry_id');
    $this->post(route('supply.inventory.furniture.store'), ($this->table)())->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', 'Duo Side Table, DUO-0001 added to the inventory.');

    $item = StockItem::query()->sole();
    $product = $item->product;
    expect($product->furniture->is_finished)->toBeTrue()
        ->and($product->is_active)->toBeTrue()
        ->and($product->images()->count())->toBe(2)
        ->and($item->size())->toBe('60 × 60 × 45 cm');

    $old = $product->images()->with('file')->get()->pluck('file.path')->all();
    $keep = $item->photos()->pluck('id')->all();
    $this->post(route('supply.inventory.furniture.update', $item), ($this->table)(['name' => 'Duo Table', 'height' => '50', 'photos' => [], 'keep' => [$keep[1]], 'main' => "k{$keep[1]}"]))->assertSessionHasNoErrors();
    expect($item->refresh()->title())->toBe('Duo Table, DUO-0001')
        ->and($product->images()->count())->toBe(1);
    Storage::disk('public')->assertExists($product->images()->sole()->file->path);

    $this->get(route('supply.inventory'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.0.kind', 'furniture')
        ->where('rows.0.details', 'Good as new')
        ->where('rows.0.edit.height', '50')
        ->where('rows.0.on_website', true)
        ->where('rows.0.history.0.title', 'Edited'));

    $this->get(route('furniture.show', $product))->assertOk();
    $this->post(route('supply.inventory.furniture.archive', $item))->assertInertiaFlash('toast.message', 'Duo Table, DUO-0001 archived.');
    expect(StockLevels::available([$item->id]))->toBe([$item->id => 0.0]);
    // Its page goes with it.
    $this->get(route('furniture.show', $product))->assertNotFound();
    $this->get(route('supply.inventory'))->assertInertia(fn (Assert $page) => $page->has('rows', 0));
    $this->post(route('supply.inventory.count', $item), ['counted' => '1', 'reason' => 'Found.'])->assertInertiaFlash('toast.type', 'error');
});

test('a returned piece is held, released, damaged and taken back like a stone, and is never a preorder', function () {
    $this->post(route('supply.inventory.furniture.store'), ($this->table)())->assertSessionHasNoErrors();
    $item = StockItem::query()->sole();
    $piece = ($this->ask)($item->product);

    // Another order wants the same piece.
    $other = qualifiedFor($this->paolo, 'Marco Reyes');
    $wanted = ($this->ask)($item->product, [], $other);
    $offer = offeredFor($other, $this->paolo, ['items' => [($this->line)($wanted)]]);

    ($this->pay)($piece);
    expect(collect(StockLevels::forInquiryItems([$piece->id]))->sole()['reserved'])->toBe(1.0);
    $this->actingAs(staff(Role::Owner))->get(route('owner.reports'))->assertInertia(fn (Assert $page) => $page->where('stock.furniture', 0));
    $this->actingAs($this->mario);
    expect(fn () => app(QuotationService::class)->respond($offer, $other->client->user, QuotationResponseDecision::Approved))
        ->toThrow('Duo Side Table is no longer in stock for this order. Sales will send a revision without it.');
    $this->post(route('supply.inventory.furniture.archive', $item))->assertInertiaFlash('toast.message', 'Duo Side Table, DUO-0001 is on an order, so it cannot be archived.');

    app(OrderVerificationService::class)->approve($this->inquiry, staff(Role::RecordsCoordinator), null);
    app(JobOrderService::class)->save($this->inquiry->refresh(), staff(Role::OperationsCoordinator), [], UploadedFile::fake()->create('JO.pdf', 40, 'application/pdf'), true);
    $this->get(route('supply.releases.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('order.projects.0.lines.0.kind', 'slab')
        ->where('order.projects.0.lines.0.returned', true)
        ->where('order.projects.0.lines.0.need', '1 piece')
        ->where('order.projects.0.lines.0.options.0.label', 'Duo Side Table, DUO-0001'));

    $this->post(route('supply.releases.release', $this->inquiry), ['slabs' => [['item_id' => $piece->id, 'slabs' => [$item->id]]]])
        ->assertInertiaFlash('toast.message', "1 piece released to {$this->inquiry->reference}.");
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);

    // Nothing can replace it, so Sales and the Project Coordinator hear it.
    $ana = staff(Role::ProjectCoordinator, 'Ana Cruz');
    app(MaterialReleaseService::class)->damaged($this->inquiry, $piece, $item, 1, 'A leg broke.', $this->mario, null);
    expect($piece->preorders()->exists())->toBeFalse()
        ->and($this->paolo->notifications()->where('type', 'stock.short')->get()->pluck('data.body')->implode(' '))->toContain('Duo Side Table, DUO-0001 was damaged. Sales sends a revision without it')
        ->and($ana->notifications()->where('type', 'stock.short')->count())->toBe(1);
});

test('a preorder tick on furniture is dropped', function () {
    $this->post(route('supply.inventory.furniture.store'), ($this->table)())->assertSessionHasNoErrors();
    $piece = ($this->ask)(StockItem::query()->sole()->product);
    ($this->ask)($this->calacatta, ['position' => 2]);
    $quotation = app(QuotationService::class)->open($this->inquiry, $this->paolo);

    $this->actingAs($this->paolo)->post(route('sales.quotations.update', [$this->inquiry, $quotation]), [
        ...pricingOf($this->inquiry, ['items' => [[...($this->line)($piece), 'is_preorder' => '1', 'expected_on' => now()->addDays(9)->toDateString()]]]), 'submit' => '1',
    ])->assertSessionHasNoErrors();
    expect($quotation->items()->sole()->is_preorder)->toBeFalse()->and($quotation->refresh()->submitted_at)->not->toBeNull();
    $this->get(route('sales.quotations.edit', [$this->inquiry, $quotation]))->assertInertia(fn (Assert $page) => $page
        ->where('quotation.projects.0.items', fn ($items) => collect($items)->pluck('can_preorder', 'name')->all() === ['Duo Side Table' => false, 'Calacatta' => true]));
});

test('nobody else changes the inventory', function (Role $role) {
    $stone = ($this->piece)();
    $this->actingAs(staff($role));

    foreach ([['stones.store', []], ['furniture.store', []], ['furniture.update', $stone], ['furniture.archive', $stone], ['materials.store', []], ['details', $stone]] as [$name, $for]) {
        $this->post(route("supply.inventory.{$name}", $for))->assertForbidden();
    }

    expect(AuditLog::query()->whereIn('event', ['stone.created', 'furniture.updated', 'stock.updated'])->exists())->toBeFalse();
})->with([Role::Sales, Role::Owner, Role::InstallationCoordinator]);

test('a held stone cannot be corrected so that it no longer fits its order', function () {
    $stone = ($this->piece)(['finish_id' => $this->polished->id, 'photos' => [($this->photo)()]]);
    $item = ($this->ask)($this->calacatta, ['width' => '320', 'length' => '160', 'size_unit' => 'cm', 'thickness' => '20', 'thickness_unit' => 'mm', 'finish_id' => $this->polished->id]);
    ($this->pay)($item);
    $save = fn (array $more) => $this->post(route('supply.inventory.details', $stone), [
        'label' => 'Calacatta I', 'width' => '3.2', 'length' => '1.6', 'thickness' => '20', 'finished' => '1', 'finish_id' => $this->polished->id, 'keep' => $stone->photos()->pluck('id')->all(), ...$more,
    ]);

    foreach ([['length' => '1.5'], ['thickness' => '30'], ['finish_id' => $this->honed->id]] as $wrong) {
        $save(['label' => 'Changed', ...$wrong])->assertInertiaFlash('toast.message', "Calacatta I is held for {$this->inquiry->reference} and would no longer fit it.");
    }

    expect($stone->refresh()->only(['label', 'length', 'thickness', 'finish_id']))->toBe(['label' => 'Calacatta I', 'length' => '1.60', 'thickness' => '20.0', 'finish_id' => $this->polished->id]);

    // Still big enough turned around, and any finish can still be put on it.
    $save(['label' => 'Calacatta Snow', 'width' => '1.7', 'length' => '3.3', 'finished' => '0', 'finish_id' => null])->assertSessionHasNoErrors();
    expect($stone->refresh()->label)->toBe('Calacatta Snow')->and($stone->length)->toBe('3.30');
});

test('a held stone that breaks while its order lets go is not made available again', function () {
    $broken = ($this->piece)();
    $item = ($this->ask)($this->calacatta);
    ($this->pay)($item);
    $other = ($this->piece)();
    $isBroken = false;
    // The damage saved by someone else shows only once this one has the lock.
    DB::listen(function (QueryExecuted $query) use (&$isBroken, $broken): void {
        if (! $isBroken && str_contains($query->sql, 'group by "m"."inquiry_item_id"')) {
            $isBroken = true;
            $this->stock->damage($broken, $this->mario, 1, 'It fell.');
        }
    });

    $this->stock->letGo($item, 1, $this->mario, 'The order is completed.');

    expect($isBroken)->toBeTrue()
        ->and(StockLevels::available([$broken->id, $other->id]))->toBe([$broken->id => 0.0, $other->id => 1.0])
        ->and(StockLevels::forInquiryItems([$item->id]))->toBe([]);
});

test('damage of a material needs how much, and a stone does not', function () {
    $grout = $this->stock->addQuantity($this->stock->newSupply($this->mario, 'Grout', null), $this->mario, ['quantity' => '3']);
    $damage = fn (StockItem $item, array $more) => $this->post(route('supply.inventory.damaged', $item), ['reason' => 'It got wet.', ...$more]);

    $damage($grout, [])->assertSessionHasErrors(['quantity' => 'Enter how much is damaged.']);
    $damage($grout, ['quantity' => '0.001'])->assertSessionHasErrors('quantity');
    expect(StockLevels::available([$grout->id])[$grout->id])->toBe(3.0);

    $damage($grout, ['quantity' => '0.5'])->assertSessionHasNoErrors();
    $stone = ($this->piece)();
    $damage($stone, [])->assertSessionHasNoErrors();
    expect(StockLevels::available([$grout->id, $stone->id]))->toBe([$grout->id => 2.5, $stone->id => 0.0]);
});

test('two people adding the same new name at once get one of it', function () {
    $type = ProductType::Stone;
    $isAdded = true;
    // What the other one saved shows once this one has the lock.
    DB::listen(function (QueryExecuted $query) use (&$isAdded, &$type): void {
        if (! $isAdded && str_contains($query->sql, 'pg_advisory_xact_lock')) {
            $isAdded = true;
            Product::query()->create(['type' => $type, 'name' => 'Aurora Gold', 'slug' => 'aurora-gold']);
        }
    });

    $isAdded = false;
    $this->post(route('supply.inventory.stones.store'), ($this->newStone)())->assertSessionHasErrors(['name' => 'Aurora Gold is already in the list.']);

    Product::query()->where('name', 'Aurora Gold')->delete();
    [$type, $isAdded] = [ProductType::Supply, false];
    $this->post(route('supply.inventory.materials.store'), ['name' => 'Aurora Gold', 'quantity' => '2'])->assertInertiaFlash('toast.message', 'Aurora Gold is already a supply.');
});

test('only supplies have low-stock alerts', function () {
    $size = $this->calacatta->variants()->create(['low_stock_level' => 5, 'position' => 0]);
    $stone = ($this->piece)();
    $stone->update(['product_variant_id' => $size->id]);
    $grout = $this->stock->addQuantity($this->stock->newSupply($this->mario, 'Grout', 5), $this->mario, ['quantity' => '6']);

    $this->stock->damage($stone, $this->mario, 1, 'It fell.');
    $this->stock->damage($grout, $this->mario, 1, 'It got wet.');

    expect($this->mario->notifications()->where('type', 'stock.low')->sole()->data)->toMatchArray([
        'title' => 'Grout is low', 'url' => route('supply.inventory', ['show' => 'materials', 'search' => 'Grout'], absolute: false),
    ])->and(StockLevels::low()->pluck('product.name')->all())->toBe(['Grout']);
});

test('Supply Operations hears once that a paid order needs a stone ordered', function () {
    $item = ($this->ask)($this->calacatta);
    $line = fn (string $quantity): array => ['items' => [[...($this->line)($item), 'quantity' => $quantity, 'is_preorder' => true, 'expected_on' => '2027-06-01']]];
    $told = fn () => $this->mario->notifications()->where('type', 'preorder.to_order')->get();
    acceptedFor($this->inquiry, $this->paolo, $line('1'));
    expect($told())->toHaveCount(0);

    paidBy($this->inquiry, staff(Role::Accounting));
    $notice = $told()->sole();
    expect($notice->data['title'])->toBe("Order Calacatta, 1 slab for {$this->inquiry->reference}")
        ->and($notice->data['body'])->toContain('The client was told it arrives Jun 1, 2027.')
        ->and($notice->data['url'])->toBe(route('supply.releases.show', $this->inquiry, absolute: false));
    // The order has not reached material release.
    $this->get($notice->data['url'])->assertOk();

    // The larger order pays the rest of its initial payment before it is followed.
    acceptedFor($this->inquiry->refresh(), $this->paolo, $line('2'));
    paidBy($this->inquiry, User::role(Role::Accounting->value)->first());
    expect($item->preorders()->sole()->quantity)->toBe('2.00')->and($told())->toHaveCount(1);
});

test('a slab can be added to a hidden stone, which stays hidden, and an archived one says who can restore it', function () {
    $this->calacatta->update(['is_active' => false]);
    $this->get(route('supply.inventory'))->assertInertia(fn (Assert $page) => $page->where('choices.stones.0.label', 'Calacatta (Hidden)'));
    $this->post(route('supply.inventory.stones.store'), ($this->form)())->assertSessionHasNoErrors();
    expect(StockItem::query()->sole()->label)->toBe('Calacatta I')->and($this->calacatta->refresh()->is_active)->toBeFalse();

    $this->calacatta->update(['archived_at' => now()]);
    $this->post(route('supply.inventory.stones.store'), ($this->form)())->assertSessionHasErrors('product_id');
    $this->post(route('supply.inventory.stones.store'), ($this->newStone)(['name' => 'calacatta']))
        ->assertSessionHasErrors(['name' => 'Calacatta is archived. The Administrator can restore it, then you can add to it.']);
});

test('a returned piece keeps its furniture type when that is switched off', function () {
    $this->post(route('supply.inventory.furniture.store'), ($this->table)())->assertSessionHasNoErrors();
    $this->furnitureType->update(['is_active' => false]);
    $item = StockItem::query()->sole();

    $this->get(route('supply.inventory'))->assertInertia(fn (Assert $page) => $page
        ->where('choices.furniture_types', [])
        ->where('rows.0.edit.furniture_type', 'Side Tables'));
    $this->post(route('supply.inventory.furniture.update', $item), ($this->table)(['name' => 'Duo Table', 'photos' => [], 'main' => null, 'keep' => $item->photos()->pluck('id')->all()]))
        ->assertSessionHasNoErrors();
});
