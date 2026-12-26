<?php

use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Enums\ProductType;
use App\Enums\QuotationResponseDecision;
use App\Enums\QuotationUnit;
use App\Enums\RefundDecision;
use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Http\Presenters\SupplyPresenter;
use App\Models\AuditLog;
use App\Models\FurnitureType;
use App\Models\Inquiry;
use App\Models\InquiryItem;
use App\Models\Product;
use App\Models\ProjectSupply;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\StoneType;
use App\Models\User;
use App\Services\JobOrderService;
use App\Services\MaterialReleaseService;
use App\Services\OrderVerificationService;
use App\Services\QuotationService;
use App\Services\RefundService;
use App\Services\StockService;
use App\Support\StockLevels;
use Database\Seeders\SupplyDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->carla = staff(Role::Accounting, 'Carla Mendoza');
    $this->tess = staff(Role::RecordsCoordinator, 'Tess Aquino');
    $this->dennis = staff(Role::OperationsCoordinator, 'Dennis Ocampo');
    $this->mario = staff(Role::SupplyOperations, 'Mario Pascual');
    $this->stock = app(StockService::class);
    $this->release = app(MaterialReleaseService::class);

    $type = StoneType::query()->create(['slug' => 'quartzite-test', 'name' => 'Quartzite', 'description' => 'Hard and bright.']);
    $this->stone = function (string $name, ?string $note = null) use ($type): Product {
        $product = Product::query()->create(['type' => ProductType::Stone, 'name' => $name, 'slug' => Str::slug($name)]);
        $product->stone()->create(['stone_type_id' => $type->id, 'origin' => 'Brazil', 'size_note' => $note]);

        return $product->load('stone');
    };
    $this->taj = ($this->stone)('Taj Mahal');

    $this->inquiry = qualifiedFor($this->paolo, 'Liza Santos');
    $this->inquiry->update(['target_date' => now()->addDays(40)->toDateString()]);
    $this->project = $this->inquiry->projects->first();
    $this->itemOf = fn (Inquiry $inquiry, Product $product, int $quantity = 2): InquiryItem => InquiryItem::query()->create([
        'inquiry_project_id' => $inquiry->projects->first()->id,
        'position' => InquiryItem::query()->where('inquiry_project_id', $inquiry->projects->first()->id)->count() + 1,
        'product_id' => $product->id,
        'width' => '302', 'length' => '191', 'size_unit' => 'cm', 'thickness' => '20', 'thickness_unit' => 'mm',
        'quantity' => $quantity,
    ]);
    $this->vanity = ($this->itemOf)($this->inquiry, $this->taj);

    $this->line = fn (InquiryItem $item, array $more = []): array => [
        'inquiry_project_id' => $item->inquiry_project_id,
        'inquiry_item_id' => $item->id,
        'name' => $item->product->name,
        'unit' => 'sqm',
        'quantity' => '11.4',
        'unit_price' => '18000',
        ...$more,
    ];
    $this->slabs = fn (Product $product, int $count = 1, array $more = []) => $this->stock->addSlabs($product, $this->mario, [
        'width' => '3.02', 'length' => '1.91', 'thickness' => '20', 'count' => $count, 'location' => 'Rack A-04', ...$more,
    ]);
    $this->held = fn (InquiryItem $item): float => (float) collect(StockLevels::forInquiryItems([$item->id]))->sum('reserved');
    $this->out = fn (InquiryItem $item): float => (float) collect(StockLevels::forInquiryItems([$item->id]))->sum('released');

    // Paid, checked and its job order out. Nothing of it is installed, so it goes straight to the materials.
    $this->toRelease = function (?Inquiry $inquiry = null): void {
        $inquiry ??= $this->inquiry;
        paidBy($inquiry, $this->carla);
        app(OrderVerificationService::class)->approve($inquiry->refresh(), $this->tess, null);
        app(JobOrderService::class)->save($inquiry->refresh(), $this->dennis, [], UploadedFile::fake()->create('JO.pdf', 40, 'application/pdf'), true);
        $inquiry->refresh();
    };
});

$pages = ['supply.releases', 'supply.inventory', 'supply.preorders', 'supply.inquiries'];

test('only Supply Operations opens their pages', function (string $page) {
    $this->get(route($page))->assertRedirect(route('login'));

    foreach ([Role::Marketing, Role::Sales, Role::Owner, Role::Accounting, Role::RecordsCoordinator, Role::OperationsCoordinator, Role::InstallationCoordinator] as $role) {
        $this->actingAs(staff($role))->get(route($page))->assertForbidden();
    }

    $this->actingAs($this->mario)->get(route($page))->assertOk();
})->with($pages);

test('Supply Operations starts at material release and can do what the documentation lists', function () {
    $this->actingAs($this->mario)->get(route('dashboard'))->assertRedirect(route('supply.releases'));
    $can = array_values(array_filter(Permission::cases(), fn (Permission $permission): bool => $this->mario->can($permission->value)));

    expect($can)->toEqualCanonicalizing([
        Permission::InventoryManage, Permission::MaterialsRelease,
        Permission::CalendarView, Permission::ChatsSend, Permission::ChatsDirect,
    ]);
});

test('slabs get their own numbers, and other stone and supplies are counted by quantity', function () {
    $slabs = ($this->slabs)($this->taj, 2, ['reason' => 'Shipment of 2 slabs']);
    $pebbles = ($this->stone)('River Pebbles', 'Diameter 2–5 cm');
    $rows = $this->stock->addQuantity($pebbles, $this->mario, ['unit' => QuotationUnit::SquareMetre, 'quantity' => '12.5', 'location' => 'Bay 2']);
    $adhesive = $this->stock->newSupply($this->mario, 'Stone adhesive, 20 kg bag', 5);
    $this->stock->addQuantity($adhesive, $this->mario, ['quantity' => '8', 'location' => 'Shelf S-01']);

    expect($slabs->pluck('code')->all())->toBe(['TAJ-0001', 'TAJ-0002'])
        ->and($slabs->first()->size())->toBe('3.02 × 1.91 m, 20 mm')
        ->and(StockLevels::available([$rows->id]))->toBe([$rows->id => 12.5])
        ->and(StockMovement::query()->where('type', StockMovementType::Received)->count())->toBe(4)
        ->and(AuditLog::query()->where('event', 'stock.received')->first()->reason)->toBe('Shipment of 2 slabs');

    // Furniture never goes in, and a slab stone is never counted by quantity.
    $chair = Product::query()->create(['type' => ProductType::Furniture, 'name' => 'Lounge chair', 'slug' => 'lounge-chair']);
    expect(fn () => $this->stock->addQuantity($chair, $this->mario, ['quantity' => '1']))->toThrow('Furniture is never kept in the inventory.')
        ->and(fn () => $this->stock->addQuantity($this->taj, $this->mario, ['quantity' => '1']))->toThrow('Taj Mahal is kept per slab.');

    $this->actingAs($this->mario)->get(route('supply.inventory'))->assertInertia(fn (Assert $page) => $page
        ->component('supply/inventory')
        ->where('tabs.0.count', 2)
        ->where('tabs.1.count', 1)
        ->where('tabs.2.count', 1)
        ->where('stats.available', 2)
        ->where('stats.stones', 1)
        ->where('rows.0.code', 'TAJ-0001')
        ->where('rows.0.state.label', 'Available')
        ->where('rows.0.location', 'Rack A-04')
        ->where('rows.0.movements.0.type', 'Received'));
});

test('a count, a move and damage each leave a movement, and stock never goes below zero', function () {
    $adhesive = $this->stock->newSupply($this->mario, 'Stone adhesive, 20 kg bag', 5);
    $row = $this->stock->addQuantity($adhesive, $this->mario, ['quantity' => '8', 'location' => 'Shelf S-01']);
    $this->actingAs($this->mario);

    $this->post(route('supply.inventory.count', $row), ['counted' => '6', 'reason' => 'Two bags were opened.'])->assertSessionHasNoErrors();
    $this->post(route('supply.inventory.move', $row), ['location' => 'Shelf S-04'])->assertSessionHasNoErrors();
    $this->post(route('supply.inventory.damaged', $row), ['quantity' => '1', 'reason' => 'The bag got wet.'])->assertSessionHasNoErrors();
    $this->post(route('supply.inventory.damaged', $row), ['quantity' => '9', 'reason' => 'Too many.'])
        ->assertInertiaFlash('toast.message', 'Only stock that is in the inventory can be marked damaged here. Released stock is marked on its order.');
    $this->post(route('supply.inventory.count', $row), ['counted' => '-1', 'reason' => 'Oops.'])->assertSessionHasErrors('counted');

    expect(StockLevels::available([$row->id]))->toBe([$row->id => 5.0])
        ->and($row->refresh()->location->name)->toBe('Shelf S-04')
        ->and(StockMovement::query()->where('type', StockMovementType::Adjusted)->sole()->quantity)->toBe('-2.00')
        ->and(AuditLog::query()->where('event', 'stock.moved')->exists())->toBeTrue();

    // Dropping to its level tells Supply Operations once.
    $notice = $this->mario->notifications()->where('type', 'stock.low')->sole();
    expect($notice->data['title'])->toBe('Stone adhesive, 20 kg bag is low')
        ->and($notice->data['body'])->toBe('5 left, at or below the level of 5.');
});

test('the initial payment holds counted stone, and a stone not counted yet is not held', function () {
    $slabs = ($this->slabs)($this->taj, 3);
    $onyx = ($this->stone)('Prisma Onyx');
    $wall = ($this->itemOf)($this->inquiry, $onyx, 1);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity), ($this->line)($wall)]]);

    expect(($this->held)($this->vanity))->toBe(0.0);

    paidBy($this->inquiry, $this->carla);

    expect(($this->held)($this->vanity))->toBe(2.0)
        ->and(($this->held)($wall))->toBe(0.0)
        ->and(StockLevels::available($slabs->pluck('id')->all()))->toBe([$slabs[0]->id => 0.0, $slabs[1]->id => 0.0, $slabs[2]->id => 1.0]);
});

test('the approval stops when a counted stone is gone', function () {
    ($this->slabs)($this->taj, 1);
    $quotation = offeredFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);

    expect(fn () => app(QuotationService::class)->respond($quotation, $this->inquiry->client->user, QuotationResponseDecision::Approved))
        ->toThrow('Taj Mahal is no longer in stock for this order. Sales will send a revision with it as a preorder.');
    expect($quotation->refresh()->response)->toBeNull()
        ->and($this->paolo->notifications()->where('type', 'stock.short')->sole()->data['body'])->toStartWith('Liza Santos could not approve R1: Taj Mahal is no longer in stock');

    // A stone nobody counted yet never stops it.
    $onyx = ($this->stone)('Prisma Onyx');
    $other = qualifiedFor($this->paolo, 'Ruth Aguilar');
    $wall = ($this->itemOf)($other, $onyx, 4);
    acceptedFor($other, $this->paolo, ['items' => [($this->line)($wall)]]);
    expect($other->refresh()->acceptedQuotation())->not->toBeNull();
});

test('a second order for the same stone gets only what is left, and Sales and Supply Operations hear it', function () {
    ($this->slabs)($this->taj, 3);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    $other = qualifiedFor($this->paolo, 'Marco Reyes');
    $lobby = ($this->itemOf)($other, $this->taj, 2);
    acceptedFor($other, $this->paolo, ['items' => [($this->line)($lobby)]]);

    paidBy($this->inquiry, $this->carla);
    paidBy($other, $this->carla);

    expect(($this->held)($this->vanity))->toBe(2.0)
        ->and(($this->held)($lobby))->toBe(1.0);
    $notice = $this->mario->notifications()->where('type', 'stock.short')->sole();
    expect($notice->data['title'])->toBe("Not enough stone in stock for {$other->reference}")
        ->and($notice->data['body'])->toBe('Taj Mahal: 1 slab short. Sales sends a revision with it as a preorder.')
        ->and($this->paolo->notifications()->where('type', 'stock.short')->count())->toBe(1);
});

test('Sales hears once when another payment takes the stone of an approved order not paid yet', function () {
    ($this->slabs)($this->taj, 3);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    $kim = staff(Role::Sales, 'Kim Reyes');
    $other = qualifiedFor($kim, 'Marco Reyes');
    $lobby = ($this->itemOf)($other, $this->taj, 1);
    acceptedFor($other, $kim, ['items' => [($this->line)($lobby)]]);
    $taken = fn () => $this->paolo->notifications()->where('type', 'stock.taken')->get();

    // One slab goes to Marco, and two are still there for Liza.
    paidBy($other, $this->carla);
    expect($taken())->toHaveCount(0);

    $third = qualifiedFor($kim, 'Ruth Aguilar');
    $wall = ($this->itemOf)($third, $this->taj, 1);
    acceptedFor($third, $kim, ['items' => [($this->line)($wall)]]);
    paidBy($third, $this->carla);

    $notice = $taken()->sole();
    expect($notice->data['title'])->toBe("Taj Mahal is no longer in stock for {$this->inquiry->reference}")
        ->and($notice->data['body'])->toStartWith('Liza Santos approved R1 but has not paid, and another order took the stone. Send a revision with Taj Mahal as a preorder')
        ->and($kim->notifications()->where('type', 'stock.taken')->count())->toBe(0);

    // Taking more tells them nothing new.
    ($this->slabs)($this->taj, 1);
    $fourth = qualifiedFor($kim, 'Ana Cruz');
    $bar = ($this->itemOf)($fourth, $this->taj, 1);
    acceptedFor($fourth, $kim, ['items' => [($this->line)($bar)]]);
    paidBy($fourth, $this->carla);
    expect($taken())->toHaveCount(1);
});

test('a revision after payment lets go of what the order no longer needs', function () {
    $slabs = ($this->slabs)($this->taj, 3);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    paidBy($this->inquiry, $this->carla);
    expect(($this->held)($this->vanity))->toBe(2.0);

    $this->vanity->update(['quantity' => 1]);
    acceptedFor($this->inquiry->refresh(), $this->paolo, ['items' => [($this->line)($this->vanity, ['quantity' => '5.7'])]]);

    expect(($this->held)($this->vanity))->toBe(1.0)
        ->and(array_sum(StockLevels::available($slabs->pluck('id')->all())))->toBe(2.0);

    // Made a preorder, it holds nothing and waits for its arrival.
    acceptedFor($this->inquiry->refresh(), $this->paolo, ['items' => [($this->line)($this->vanity, ['is_preorder' => true, 'expected_on' => now()->addDays(20)->toDateString()])]]);

    expect(($this->held)($this->vanity))->toBe(0.0)
        ->and($this->vanity->preorders()->sole()->expected_at->toDateString())->toBe(now()->addDays(20)->toDateString());
});

test('the materials go out slab by slab, and the order moves to Not started when nothing is left', function () {
    $slabs = ($this->slabs)($this->taj, 3);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    ($this->toRelease)();

    expect($this->inquiry->status)->toBe(InquiryStatus::PreparingMaterials);
    $notice = $this->mario->notifications()->where('type', 'materials.ready')->sole();
    expect($notice->data['title'])->toBe("{$this->inquiry->reference} is ready for its materials")
        ->and($notice->data['url'])->toBe(route('supply.releases.show', $this->inquiry, absolute: false));

    $this->actingAs($this->mario)->get(route('supply.releases'))->assertInertia(fn (Assert $page) => $page
        ->component('supply/releases')
        ->where('tabs.0.count', 1)
        ->where('releases.0.reference', $this->inquiry->reference)
        ->where('releases.0.state.label', 'Not started')
        ->where('staff.counts.release', 1));
    $this->get(route('supply.releases.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->component('supply/release')
        ->where('order.projects.0.lines.0.name', 'Taj Mahal')
        ->where('order.projects.0.lines.0.need', '2 slabs, 11.4 sqm')
        ->where('order.projects.0.lines.0.state.label', 'To pick')
        ->where('order.projects.0.lines.0.options', fn ($options) => collect($options)->pluck('held')->all() === [true, true, false])
        ->where('order.blocker', null));

    // Picking a slab other than the held one lets the held one go.
    $this->post(route('supply.releases.slabs', $this->inquiry), ['item_id' => $this->vanity->id, 'slabs' => [$slabs[2]->id]])
        ->assertInertiaFlash('toast.message', '1 slab of Taj Mahal released.');

    expect(($this->out)($this->vanity))->toBe(1.0)
        ->and(($this->held)($this->vanity))->toBe(1.0)
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials);

    // The same slab cannot go out twice.
    $this->post(route('supply.releases.slabs', $this->inquiry), ['item_id' => $this->vanity->id, 'slabs' => [$slabs[2]->id]])
        ->assertInertiaFlash('toast.message', 'Only 0 slabs of TAJ-0003, Taj Mahal is available.');

    $held = collect(StockLevels::forInquiryItems([$this->vanity->id]))->firstWhere('reserved', '>', 0)['stock_item_id'];
    $this->post(route('supply.releases.slabs', $this->inquiry), ['item_id' => $this->vanity->id, 'slabs' => [$held]]);

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted)
        ->and(AuditLog::query()->where('event', 'materials.released')->count())->toBe(2);
});

test('a slab held for another order cannot be picked', function () {
    $slabs = ($this->slabs)($this->taj, 2);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    ($this->toRelease)();
    $other = qualifiedFor($this->paolo, 'Marco Reyes');
    $lobby = ($this->itemOf)($other, $this->taj, 1);
    $extra = ($this->slabs)($this->taj, 1)->first();
    acceptedFor($other, $this->paolo, ['items' => [($this->line)($lobby)]]);
    paidBy($other, $this->carla);
    $this->vanity->update(['quantity' => 3]);

    expect(fn () => $this->release->releaseSlabs($this->inquiry, $this->vanity, [$extra->id], $this->mario))
        ->toThrow("{$extra->code} is held for another order.");
});

test('supplies go out once they are in stock, and what comes back returns to the inventory', function () {
    acceptedFor($this->inquiry, $this->paolo, ['items' => [['inquiry_project_id' => $this->project->id, 'name' => 'Labor', 'unit' => 'pc', 'quantity' => '1', 'unit_price' => '5000']]]);
    ($this->toRelease)();
    $adhesive = $this->stock->newSupply($this->mario, 'Stone adhesive, 20 kg bag', null);
    $this->stock->addQuantity($adhesive, $this->mario, ['quantity' => '2', 'location' => 'Shelf S-01']);
    $supply = ProjectSupply::query()->create(['inquiry_project_id' => $this->project->id, 'product_id' => $adhesive->id, 'quantity' => '3', 'added_by' => $this->mario->id, 'created_at' => now()]);
    $this->actingAs($this->mario);

    $this->post(route('supply.releases.supply', [$this->inquiry, $supply]))
        ->assertInertiaFlash('toast.message', 'Only 2 of Stone adhesive, 20 kg bag is in stock and 3 are needed. Add the rest to the inventory first.');

    $this->stock->addQuantity($adhesive, $this->mario, ['quantity' => '4', 'location' => 'Shelf S-02']);
    $this->post(route('supply.releases.supply', [$this->inquiry, $supply]))->assertInertiaFlash('toast.message', 'Stone adhesive, 20 kg bag released to Staircase.');

    expect(MaterialReleaseService::suppliesReleased($this->inquiry->load(MaterialReleaseService::LOAD)))->toBe([$supply->id => 3.0])
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);

    $this->post(route('supply.releases.take-back', [$this->inquiry, $supply]), ['quantity' => '1'])->assertSessionHasNoErrors();
    $this->post(route('supply.releases.take-back', [$this->inquiry, $supply]), ['quantity' => '5'])->assertSessionHasErrors(['quantity' => 'Up to 2 can come back.']);

    expect(supplyInStock($adhesive))->toBe(4.0);
});

test('supplies added after the materials went out reach Supply Operations without changing the status', function () {
    acceptedFor($this->inquiry, $this->paolo, ['items' => [['inquiry_project_id' => $this->project->id, 'name' => 'Labor', 'unit' => 'pc', 'quantity' => '1', 'unit_price' => '5000']]]);
    ($this->toRelease)();
    $this->actingAs($this->mario)->post(route('supply.releases.confirm', $this->inquiry))->assertRedirect(route('supply.releases'));
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);

    $adhesive = $this->stock->newSupply($this->mario, 'Grout, light gray', null);
    ProjectSupply::query()->create(['inquiry_project_id' => $this->project->id, 'product_id' => $adhesive->id, 'quantity' => '2', 'added_by' => $this->mario->id, 'created_at' => now()]);

    $this->get(route('supply.releases', ['tab' => 'supplies']))->assertInertia(fn (Assert $page) => $page
        ->where('tabs.1.count', 1)
        ->where('releases.0.state.label', 'More supplies'));
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);
});

test('preorders wait at Sourcing, and a stone that arrives is held for its order', function () {
    $onyx = ($this->stone)('Prisma Onyx');
    $wall = ($this->itemOf)($this->inquiry, $onyx, 1);
    $date = now()->addDays(10)->toDateString();
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($wall, ['is_preorder' => true, 'expected_on' => $date])]]);
    ($this->toRelease)();

    $preorder = $wall->preorders()->sole();
    expect($this->inquiry->status)->toBe(InquiryStatus::Sourcing)
        ->and($preorder->ordered_at)->not->toBeNull()
        ->and($preorder->expected_at->toDateString())->toBe($date);

    $this->actingAs($this->mario)->get(route('supply.preorders'))->assertInertia(fn (Assert $page) => $page
        ->component('supply/preorders')
        ->where('preorders.0.name', 'Prisma Onyx, 1 slab')
        ->where('preorders.0.reference', $this->inquiry->reference)
        ->where('preorders.0.width', '3.02'));

    // A new date goes to Sales and the client, with its reason.
    $this->post(route('supply.preorders.date', $preorder), ['expected_at' => now()->addDays(15)->toDateString(), 'reason' => 'The shipment missed its boat.'])->assertSessionHasNoErrors();
    expect($this->paolo->notifications()->where('type', 'preorder.date_changed')->sole()->data['body'])->toBe('The shipment missed its boat.')
        ->and($this->inquiry->client->user->notifications()->where('type', 'preorder.date_changed')->sole()->data['title'])->toStartWith('Prisma Onyx now arrives');

    $this->post(route('supply.preorders.arrived', $preorder), ['width' => '3.1', 'length' => '1.9', 'thickness' => '20', 'location' => 'Rack C-01'])->assertSessionHasNoErrors();

    expect($preorder->refresh()->arrived_at)->not->toBeNull()
        ->and(($this->held)($wall))->toBe(1.0)
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials)
        ->and($this->dennis->notifications()->where('type', 'preorder.arrived')->exists())->toBeTrue();
});

test('finished furniture is ordered from its brand, checked when it arrives, and ordered again when damaged', function () {
    $type = FurnitureType::query()->create(['slug' => 'wardrobe', 'name' => 'Wardrobe']);
    $wardrobe = Product::query()->create(['type' => ProductType::Furniture, 'name' => 'Walk-in wardrobe', 'slug' => 'walk-in-wardrobe']);
    $wardrobe->furniture()->create(['furniture_type_id' => $type->id, 'is_finished' => true]);
    $piece = ($this->itemOf)($this->inquiry, $wardrobe, 1);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($piece, ['unit' => 'pc', 'quantity' => '1', 'is_preorder' => true, 'expected_on' => now()->addDays(30)->toDateString()])]]);
    ($this->toRelease)();
    $preorder = $piece->preorders()->sole();
    $this->actingAs($this->mario);

    expect($preorder->ordered_at)->toBeNull();
    $this->post(route('supply.preorders.arrived', $preorder), ['checked' => true])->assertInertiaFlash('toast.message', 'Mark Walk-in wardrobe as ordered first.');
    $this->post(route('supply.preorders.ordered', $preorder));
    $this->post(route('supply.preorders.arrived', $preorder))->assertSessionHasErrors(['checked' => 'Check the piece before you mark it as arrived.']);
    $this->post(route('supply.preorders.arrived', $preorder), ['checked' => true])->assertSessionHasNoErrors();

    expect(StockItem::query()->where('product_id', $wardrobe->id)->exists())->toBeFalse()
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);

    $this->post(route('supply.preorders.reorder', $preorder), ['reason' => 'A door is scratched.'])->assertSessionHasNoErrors();
    expect($preorder->refresh()->arrived_at)->toBeNull()
        ->and($preorder->ordered_at)->toBeNull();
});

test('a released slab that breaks is replaced, or becomes a preorder when there is none', function () {
    $slabs = ($this->slabs)($this->taj, 3);
    $this->vanity->update(['quantity' => 1]);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    ($this->toRelease)();
    $first = collect(StockLevels::forInquiryItems([$this->vanity->id]))->first()['stock_item_id'];
    $this->release->releaseSlabs($this->inquiry, $this->vanity, [$first], $this->mario);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);
    $this->actingAs($this->mario);

    $this->post(route('supply.releases.damaged', $this->inquiry), ['item_id' => $this->vanity->id, 'stock_item_id' => $first, 'reason' => 'It cracked while it was cut.'])->assertSessionHasNoErrors();

    expect(($this->out)($this->vanity))->toBe(0.0)
        ->and(($this->held)($this->vanity))->toBe(1.0)
        ->and(StockMovement::query()->where('type', StockMovementType::Damaged)->sole()->inquiry_item_id)->toBe($this->vanity->id);

    // With the rest gone, the next break makes it a preorder.
    $second = collect(StockLevels::forInquiryItems([$this->vanity->id]))->firstWhere('reserved', '>', 0)['stock_item_id'];
    $this->release->releaseSlabs($this->inquiry->refresh(), $this->vanity, [$second], $this->mario);
    $this->stock->damage(StockItem::query()->whereKey(collect($slabs)->pluck('id'))->whereNotIn('id', [$first, $second])->sole(), $this->mario, 1, 'Chipped on the rack.');

    $this->post(route('supply.releases.damaged', $this->inquiry), ['item_id' => $this->vanity->id, 'stock_item_id' => $second, 'reason' => 'It broke on delivery.'])
        ->assertSessionHasErrors(['expected_at' => 'There is no replacement in stock. Enter when one arrives, so it becomes a preorder.']);
    $this->post(route('supply.releases.damaged', $this->inquiry), ['item_id' => $this->vanity->id, 'stock_item_id' => $second, 'reason' => 'It broke on delivery.', 'expected_at' => now()->addDays(14)->toDateString()])->assertSessionHasNoErrors();

    expect($this->vanity->preorders()->sole()->quantity)->toBe('1.00');
});

test('a cancelled order whose materials went out waits at For refund until Supply Operations checks the returns', function () {
    $slabs = ($this->slabs)($this->taj, 2);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    ($this->toRelease)();
    $this->release->releaseSlabs($this->inquiry, $this->vanity, [$slabs[0]->id], $this->mario);
    $refunds = app(RefundService::class);
    $refund = $refunds->request($this->inquiry->refresh(), $this->paolo, 0, 'The client is moving abroad.');
    $refunds->decide($refund, staff(Role::Owner), RefundDecision::Approved);

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::ForRefund)
        ->and($this->mario->notifications()->where('type', 'stock.returns')->sole()->data['url'])->toBe(route('supply.returns.show', $this->inquiry, absolute: false));

    $this->actingAs($this->mario)->get(route('supply.releases', ['tab' => 'returns']))->assertInertia(fn (Assert $page) => $page
        ->where('tabs.2.count', 1)
        ->where('releases.0.action', 'Check returns'));
    $this->get(route('supply.returns.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->component('supply/returns')
        ->where('order.waiting', true)
        ->where('order.stone.0.name', "Taj Mahal, {$slabs[0]->code}"));

    $this->post(route('supply.returns.store', $this->inquiry), [
        'stone' => [['inquiry_item_id' => $this->vanity->id, 'stock_item_id' => $slabs[0]->id, 'back' => 1, 'damaged' => 0, 'location' => 'Rack B-03']],
        'note' => 'Not cut yet.',
    ])->assertRedirect(route('supply.releases', ['tab' => 'returns']));

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Cancelled)
        ->and(StockLevels::available($slabs->pluck('id')->all()))->toBe([$slabs[0]->id => 1.0, $slabs[1]->id => 1.0])
        ->and($slabs[0]->refresh()->location->name)->toBe('Rack B-03')
        ->and(AuditLog::query()->where('event', 'stock.returns_checked')->sole()->reason)->toBe('Not cut yet.');
});

test('a cancelled order with nothing released lets its held stock go at once', function () {
    ($this->slabs)($this->taj, 2);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    paidBy($this->inquiry, $this->carla);
    $refunds = app(RefundService::class);
    $refunds->decide($refunds->request($this->inquiry->refresh(), $this->paolo, 0, 'Changed their mind.'), staff(Role::Owner), RefundDecision::Approved);

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Cancelled)
        ->and(($this->held)($this->vanity))->toBe(0.0);
});

test('Supply Operations reads a paid order and its materials', function () {
    ($this->slabs)($this->taj, 2);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    $this->actingAs($this->mario)->get(route('supply.inquiries.show', $this->inquiry))->assertForbidden();

    paidBy($this->inquiry, $this->carla);
    $this->get(route('supply.inquiries'))->assertInertia(fn (Assert $page) => $page
        ->component('supply/inquiries')
        ->where('inquiries.0.reference', $this->inquiry->reference));
    $this->get(route('supply.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->component('supply/inquiry')
        ->where('supply.url', null)
        ->where('supply.lines.0.name', 'Taj Mahal'));
});

function supplyInStock(Product $product): float
{
    return SupplyPresenter::suppliesInStock([$product->id])[$product->id] ?? 0;
}

test('the Reports page shows the stock on hand, the preorders and the late arrivals', function () {
    ($this->slabs)($this->taj, 3);
    $pebbles = ($this->stone)('River Pebbles', 'Diameter 2–5 cm');
    $this->stock->addQuantity($pebbles, $this->mario, ['unit' => QuotationUnit::SquareMetre, 'quantity' => '12.5']);
    $grout = $this->stock->newSupply($this->mario, 'Grout, warm gray, 5 kg bag', 5);
    $this->stock->addQuantity($grout, $this->mario, ['quantity' => '3']);
    $onyx = ($this->stone)('Prisma Onyx');
    $wall = ($this->itemOf)($this->inquiry, $onyx, 1);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity), ($this->line)($wall, ['is_preorder' => true, 'expected_on' => now()->addDays(3)->toDateString()])]]);
    paidBy($this->inquiry, $this->carla);
    $owner = staff(Role::Owner);

    $this->actingAs($owner)->get(route('owner.reports'))->assertInertia(fn (Assert $page) => $page
        ->where('stock.slabs', 1)
        ->where('stock.stones', 1)
        ->where('stock.held', 2)
        ->where('stock.other', ['12.5 sqm'])
        ->where('stock.supplies', 1)
        ->where('stock.low', [['name' => 'Grout, warm gray, 5 kg bag', 'left' => '3', 'level' => 5]])
        ->where('preorders.waiting', 1)
        ->where('preorders.late', 0)
        ->where('preorders.next', now()->addDays(3)->format('M j, Y'))
        ->where('preorders.rows', []));

    $this->travel(5)->days();
    $this->get(route('owner.reports'))->assertInertia(fn (Assert $page) => $page
        ->where('preorders.late', 1)
        ->where('preorders.rows.0.name', 'Prisma Onyx, 1 slab')
        ->where('preorders.rows.0.reference', $this->inquiry->reference)
        ->where('preorders.rows.0.late', '2 days')
        ->where('preorders.rows.0.url', route('owner.inquiries.show', $this->inquiry, absolute: false)));

    // Accounting reads the same page.
    $this->actingAs($this->carla)->get(route('owner.reports'))->assertInertia(fn (Assert $page) => $page->where('stock.held', 2));
});

test('the demo data fills every Supply Operations page', function () {
    Http::preventStrayRequests();
    $this->seed();
    $this->seed(SupplyDemoSeeder::class);
    $mario = User::query()->where('email', 'supply@example.com')->sole();

    $this->actingAs($mario)->get(route('supply.releases'))->assertInertia(fn (Assert $page) => $page
        ->where('tabs.0.count', 4)
        ->where('releases', fn ($rows) => collect($rows)->pluck('client')->sort()->values()->all() === ['Carmen Lopez', 'Dante Flores', 'Mia Reyes', 'Paula Santos']));
    $this->get(route('supply.inventory'))->assertInertia(fn (Assert $page) => $page
        ->where('stats.available', 11)
        ->where('stats.reserved', 3)
        ->where('stats.low', 1)
        ->where('stats.preorders', 1));

    foreach (['supply.preorders', 'supply.inquiries'] as $page) {
        $this->get(route($page))->assertOk();
    }

    $carmen = Inquiry::query()->whereHas('client', fn ($client) => $client->where('full_name', 'Carmen Lopez'))->sole();
    $this->get(route('supply.releases.show', $carmen))->assertInertia(fn (Assert $page) => $page
        ->where('order.projects.0.lines.0.state.label', 'To pick'));

    // A second time adds nothing.
    $count = StockMovement::query()->count();
    $this->seed(SupplyDemoSeeder::class);
    expect(StockMovement::query()->count())->toBe($count);
});
