<?php

use App\Enums\Fulfillment;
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
use App\Models\Installer;
use App\Models\Payment;
use App\Models\Preorder;
use App\Models\Product;
use App\Models\ProjectSupply;
use App\Models\QuotationItem;
use App\Models\Service;
use App\Models\Size;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\StoneType;
use App\Models\Thickness;
use App\Models\User;
use App\Queries\SupplyWork;
use App\Services\InquiryService;
use App\Services\InstallerService;
use App\Services\JobOrderService;
use App\Services\MaterialReleaseService;
use App\Services\OrderVerificationService;
use App\Services\PaymentService;
use App\Services\QuotationService;
use App\Services\RefundService;
use App\Services\StockService;
use App\Services\WorkNotifier;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\StockLevels;
use Database\Seeders\SupplyDemoSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Size::query()->create(['width' => '3.1', 'length' => '1.9', 'unit' => 'm']);
    Size::query()->create(['width' => '3.02', 'length' => '1.91', 'unit' => 'm']);
    Thickness::query()->create(['value' => '20', 'unit' => 'mm']);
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
    $this->slabs = fn (Product $product, int $count = 1, array $more = []) => Collection::times($count, fn () => $this->stock->addPiece($product, $this->mario, [
        'width' => '3.02', 'length' => '1.91', 'thickness' => '20', ...$more,
    ]));
    // Stone counted by its unit, from before every stone was one piece.
    $this->counted = function (Product $product, string $quantity): StockItem {
        $row = StockItem::query()->create(['product_id' => $product->id, 'unit' => QuotationUnit::SquareMetre]);
        $this->stock->record($row, StockMovementType::Received, (float) $quantity, $this->mario, 'Received.');

        return $row;
    };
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

$pages = ['supply.releases', 'supply.inventory', 'supply.inquiries'];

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

test('each stone gets its own number and label, and supplies are counted by quantity', function () {
    $slabs = ($this->slabs)($this->taj, 2, ['reason' => 'Shipment of 2 slabs']);
    $adhesive = $this->stock->newSupply($this->mario, 'Stone adhesive, 20 kg bag', 5);
    $this->stock->addQuantity($adhesive, $this->mario, ['quantity' => '8']);

    expect($slabs->pluck('code')->all())->toBe(['TAJ-0001', 'TAJ-0002'])
        ->and($slabs->pluck('label')->all())->toBe(['Taj Mahal I', 'Taj Mahal II'])
        ->and($slabs->first()->size())->toBe('3.02 × 1.91 m, 20 mm')
        ->and(StockMovement::query()->where('type', StockMovementType::Received)->count())->toBe(3)
        ->and(AuditLog::query()->where('event', 'stock.received')->first()->reason)->toBe('Shipment of 2 slabs');

    // Furniture Regray makes never goes in, and a stone is never counted by quantity.
    $chair = Product::query()->create(['type' => ProductType::Furniture, 'name' => 'Lounge chair', 'slug' => 'lounge-chair']);
    expect(fn () => $this->stock->addQuantity($this->taj, $this->mario, ['quantity' => '1']))->toThrow('Taj Mahal is added one piece at a time.')
        ->and(fn () => $this->stock->addPiece($chair, $this->mario, ['width' => '1', 'length' => '1']))->toThrow('Lounge chair is not kept piece by piece.');
});

test('a count and damage each leave a movement, and stock never goes below zero', function () {
    $adhesive = $this->stock->newSupply($this->mario, 'Stone adhesive, 20 kg bag', 5);
    $row = $this->stock->addQuantity($adhesive, $this->mario, ['quantity' => '8']);
    $this->actingAs($this->mario);

    $this->post(route('supply.inventory.count', $row), ['counted' => '6', 'reason' => 'Two bags were opened.'])->assertSessionHasNoErrors();
    $this->post(route('supply.inventory.damaged', $row), ['quantity' => '1', 'reason' => 'The bag got wet.'])->assertSessionHasNoErrors();
    $this->post(route('supply.inventory.damaged', $row), ['quantity' => '9', 'reason' => 'Too many.'])->assertSessionHasErrors('quantity');
    $this->post(route('supply.inventory.count', $row), ['counted' => '-1', 'reason' => 'Oops.'])->assertSessionHasErrors('counted');

    expect(StockLevels::available([$row->id]))->toBe([$row->id => 5.0])
        ->and(StockMovement::query()->where('type', StockMovementType::Adjusted)->sole()->quantity)->toBe('-2.00');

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
        ->component('supply/release')
        ->has('waiting', 1)
        ->where('waiting.0.kind', 'Release')
        ->where('waiting.0.waiting', '40 days')
        ->where('waiting.0.amount', '2 slabs to release')
        ->where('order.reference', $this->inquiry->reference)
        ->where('order.box.rows.0', ['Released', '0 of 2 slabs'])
        ->where('order.can_release', true)
        ->where('staff.counts.release', 1));
    $this->get(route('supply.releases.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->component('supply/release')
        ->where('order.projects.0.lines.0.name', 'Taj Mahal')
        ->where('order.projects.0.lines.0.need', '2 slabs, 11.4 sqm')
        ->where('order.projects.0.lines.0.state.label', 'To release')
        ->where('order.projects.0.lines.0.options', fn ($options) => collect($options)->pluck('held')->all() === [true, true, false])
        ->where('order.blocker', null));

    // Picking a slab other than the held one lets the held one go.
    $this->post(route('supply.releases.release', $this->inquiry), ['slabs' => [['item_id' => $this->vanity->id, 'slabs' => [$slabs[2]->id]]]])
        ->assertInertiaFlash('toast.message', "1 slab released to {$this->inquiry->reference}.");

    expect(($this->out)($this->vanity))->toBe(1.0)
        ->and(($this->held)($this->vanity))->toBe(1.0)
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials);

    // The same slab cannot go out twice.
    $this->post(route('supply.releases.release', $this->inquiry), ['slabs' => [['item_id' => $this->vanity->id, 'slabs' => [$slabs[2]->id]]]])
        ->assertInertiaFlash('toast.message', 'Only 0 slabs of Taj Mahal III, TAJ-0003 is available.');

    $held = collect(StockLevels::forInquiryItems([$this->vanity->id]))->firstWhere('reserved', '>', 0)['stock_item_id'];
    $this->post(route('supply.releases.release', $this->inquiry), ['slabs' => [['item_id' => $this->vanity->id, 'slabs' => [$held]]]]);

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted)
        ->and(AuditLog::query()->where('event', 'materials.released')->count())->toBe(2);
});

test('everything picked goes out at once, or nothing does', function () {
    $slabs = ($this->slabs)($this->taj, 2);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    ($this->toRelease)();
    $grout = $this->stock->newSupply($this->mario, 'Grout, light gray', null);
    $supply = ProjectSupply::query()->create(['inquiry_project_id' => $this->project->id, 'product_id' => $grout->id, 'quantity' => '2', 'added_by' => $this->mario->id, 'created_at' => now()]);
    $picked = ['slabs' => [['item_id' => $this->vanity->id, 'slabs' => $slabs->pluck('id')->all()]], 'supplies' => [$supply->id]];
    $this->actingAs($this->mario);

    $this->post(route('supply.releases.release', $this->inquiry), [])->assertSessionHasErrors(['slabs' => 'Pick what to release.']);
    $this->post(route('supply.releases.release', $this->inquiry), $picked);
    expect(($this->out)($this->vanity))->toBe(0.0);

    $this->stock->addQuantity($grout, $this->mario, ['quantity' => '2']);
    $this->post(route('supply.releases.release', $this->inquiry), $picked)
        ->assertInertiaFlash('toast.message', "2 slabs and 1 supply released to {$this->inquiry->reference}.");
    expect(($this->out)($this->vanity))->toBe(2.0)
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);
});

test('a preorder can arrive before its order reaches material release', function () {
    $wall = ($this->itemOf)($this->inquiry, ($this->stone)('Prisma Onyx'), 1);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($wall, ['is_preorder' => true, 'expected_on' => now()->addDays(10)->toDateString()])]]);
    paidBy($this->inquiry, $this->carla);

    $this->actingAs($this->mario)->get(route('supply.releases'))->assertInertia(fn (Assert $page) => $page->has('waiting', 0));
    $this->get(route('supply.releases.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('order.reference', $this->inquiry->reference));
    $this->post(route('supply.preorders.arrived', $wall->preorders()->sole()), ['width' => '3.1', 'length' => '1.9', 'thickness' => '20'])->assertSessionHasNoErrors();
    expect(($this->held)($wall))->toBe(1.0);
    // The notice about the preorder still opens something.
    $this->followingRedirects()->get(route('supply.releases.show', $this->inquiry))->assertOk()->assertInertia(fn (Assert $page) => $page->component('supply/inquiry'));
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
        ->toThrow("{$extra->title()} is held for another order.");
});

test('supplies go out once they are in stock, and what comes back returns to the inventory', function () {
    acceptedFor($this->inquiry, $this->paolo, ['items' => [['inquiry_project_id' => $this->project->id, 'name' => 'Labor', 'unit' => 'pc', 'quantity' => '1', 'unit_price' => '5000']]]);
    ($this->toRelease)();
    $adhesive = $this->stock->newSupply($this->mario, 'Stone adhesive, 20 kg bag', null);
    $this->stock->addQuantity($adhesive, $this->mario, ['quantity' => '2']);
    $supply = ProjectSupply::query()->create(['inquiry_project_id' => $this->project->id, 'product_id' => $adhesive->id, 'quantity' => '3', 'added_by' => $this->mario->id, 'created_at' => now()]);
    $this->actingAs($this->mario);

    $this->post(route('supply.releases.release', $this->inquiry), ['supplies' => [$supply->id]])
        ->assertInertiaFlash('toast.message', 'Only 2 of Stone adhesive, 20 kg bag is in stock and 3 are needed. Add the rest to the inventory first.');

    $this->stock->addQuantity($adhesive, $this->mario, ['quantity' => '4']);
    $this->post(route('supply.releases.release', $this->inquiry), ['supplies' => [$supply->id]])->assertInertiaFlash('toast.message', "1 supply released to {$this->inquiry->reference}.");

    expect(MaterialReleaseService::suppliesReleased($this->inquiry->load(MaterialReleaseService::LOAD)))->toBe([$supply->id => 3.0])
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);

    $this->post(route('supply.releases.take-back', [$this->inquiry, $supply]), ['quantity' => '1'])->assertSessionHasNoErrors();
    $this->post(route('supply.releases.take-back', [$this->inquiry, $supply]), ['quantity' => '5'])->assertSessionHasErrors(['quantity' => 'Up to 2 can come back.']);

    expect(supplyInStock($adhesive))->toBe(4.0);
});

test('supplies added after the materials went out reach Supply Operations without changing the status', function () {
    acceptedFor($this->inquiry, $this->paolo, ['items' => [['inquiry_project_id' => $this->project->id, 'name' => 'Labor', 'unit' => 'pc', 'quantity' => '1', 'unit_price' => '5000']]]);
    ($this->toRelease)();
    $this->actingAs($this->mario)->post(route('supply.releases.confirm', $this->inquiry))->assertRedirect(route('supply.releases.show', $this->inquiry));
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);

    $adhesive = $this->stock->newSupply($this->mario, 'Grout, light gray', null);
    ProjectSupply::query()->create(['inquiry_project_id' => $this->project->id, 'product_id' => $adhesive->id, 'quantity' => '2', 'added_by' => $this->mario->id, 'created_at' => now()]);

    $this->get(route('supply.releases'))->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 1)
        ->where('waiting.0.kind', 'Supplies')
        ->where('url', route('supply.releases.show', $this->inquiry, absolute: false)));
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
        ->and($preorder->expected_at->toDateString())->toBe($date);

    $this->actingAs($this->mario)->get(route('supply.releases'))->assertInertia(fn (Assert $page) => $page
        ->where('waiting.0.amount', '1 slab to arrive')
        ->where('order.kind.label', 'Preorder')
        ->where('order.can_release', false)
        ->where('order.projects.0.lines.0.preorders.0.quantity', '1 slab')
        ->where('order.projects.0.lines.0.preorders.0.width', '3.02'));

    // A new date goes to Sales and the client, with its reason.
    $this->post(route('supply.preorders.date', $preorder), ['expected_at' => now()->addDays(15)->toDateString(), 'reason' => 'The shipment missed its boat.'])->assertSessionHasNoErrors();
    expect($this->paolo->notifications()->where('type', 'preorder.date_changed')->sole()->data['body'])->toBe('The shipment missed its boat.')
        ->and($this->inquiry->client->user->notifications()->where('type', 'preorder.date_changed')->sole()->data['title'])->toStartWith('Prisma Onyx now arrives');

    $this->post(route('supply.preorders.arrived', $preorder), ['width' => '3.1', 'length' => '1.9', 'thickness' => '20'])->assertSessionHasNoErrors();

    expect($preorder->refresh()->arrived_at)->not->toBeNull()
        ->and(($this->held)($wall))->toBe(1.0)
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials)
        ->and($this->dennis->notifications()->where('type', 'preorder.arrived')->exists())->toBeTrue();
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
    // The order is past material release, and its replacement still has to go out.
    $this->get(route('supply.releases'))->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 1)
        ->where('waiting.0.amount', '1 slab to release'));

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
        ->and($this->mario->notifications()->where('type', 'stock.returns')->sole()->data['url'])->toBe(route('supply.releases.show', $this->inquiry, absolute: false));

    $this->actingAs($this->mario)->get(route('supply.releases'))->assertInertia(fn (Assert $page) => $page
        ->where('waiting.0.amount', '1 slab to check')
        ->where('returns.waiting', true)
        ->where('returns.stone.0.name', "Taj Mahal I, {$slabs[0]->code}"));
    $this->get(route('supply.returns.show', $this->inquiry))->assertRedirect(route('supply.releases.show', $this->inquiry));

    $this->post(route('supply.returns.store', $this->inquiry), [
        'stone' => [['inquiry_item_id' => $this->vanity->id, 'stock_item_id' => $slabs[0]->id, 'back' => 1, 'damaged' => 0]],
        'note' => 'Not cut yet.',
    ])->assertRedirect(route('supply.releases'));

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Cancelled)
        ->and(StockLevels::available($slabs->pluck('id')->all()))->toBe([$slabs[0]->id => 1.0, $slabs[1]->id => 1.0])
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
        ->where('inquiries.0.reference', $this->inquiry->reference)
        ->where('inquiries.0.materials_url', null));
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
    ($this->counted)($pebbles, '12.5');
    $table = Product::query()->create(['type' => ProductType::Furniture, 'name' => 'Duo Table', 'slug' => 'duo-table']);
    $table->furniture()->create(['furniture_type_id' => FurnitureType::query()->create(['slug' => 'tables', 'name' => 'Tables'])->id, 'is_finished' => true]);
    $this->stock->addPiece($table, $this->mario, ['width' => '1', 'length' => '1']);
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
        ->where('stock.furniture', 1)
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
    clearStockPhotos();
    $mario = User::query()->where('email', 'supply@example.com')->sole();

    $this->actingAs($mario)->get(route('supply.releases'))->assertInertia(fn (Assert $page) => $page
        ->where('waiting', fn ($rows) => collect($rows)->pluck('who')->filter(fn ($who) => str($who)->startsWith(['Carmen Lopez', 'Dante Flores', 'Mia Reyes', 'Paula Santos']))->count() === 4));
    $this->get(route('supply.inventory'))->assertInertia(fn (Assert $page) => $page
        ->where('paging.total', 19)
        ->where('rows.1.name', 'Aurora Gold')
        ->where('rows.1.on_website', true)
        ->where('rows.1.pieces.0.label', 'Aurora Gold I'));
    $this->get(route('supply.inquiries'))->assertOk();

    $carmen = Inquiry::query()->whereHas('client', fn ($client) => $client->where('full_name', 'Carmen Lopez'))->sole();
    $this->get(route('supply.releases.show', $carmen))->assertInertia(fn (Assert $page) => $page
        ->where('order.projects.0.lines.0.state.label', 'To release'));

    // A second time adds nothing.
    $count = StockMovement::query()->count();
    $this->seed(SupplyDemoSeeder::class);
    expect(StockMovement::query()->count())->toBe($count);
});

/** A revision the client approved, with its job order updated when that is needed. */
function revised(object $test, array $lines): void
{
    acceptedFor($test->inquiry->refresh(), $test->paolo, ['items' => $lines]);

    if (JobOrderService::needsUpdate($test->inquiry->refresh()->load(JobOrderService::LOAD))) {
        app(JobOrderService::class)->save($test->inquiry->refresh(), $test->dennis, [], UploadedFile::fake()->create('JO2.pdf', 40, 'application/pdf'), true);
    }

    $test->inquiry->refresh();
}

test('a preorder stone that arrived stays held through a revision, and a waiting one follows it', function () {
    $wall = ($this->itemOf)($this->inquiry, ($this->stone)('Prisma Onyx'), 2);
    $line = fn (int $days, array $more = []): array => ($this->line)($wall, ['is_preorder' => true, 'expected_on' => now()->addDays($days)->toDateString(), ...$more]);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [$line(10)]]);
    ($this->toRelease)();

    // More slabs, later.
    $wall->update(['quantity' => 3]);
    revised($this, [$line(30)]);
    $preorder = $wall->preorders()->sole();
    expect($preorder->quantity)->toBe('3.00')
        ->and($preorder->expected_at->toDateString())->toBe(now()->addDays(30)->toDateString());

    // A date Supply Operations set stays when the revision changes only the price.
    $this->travel(1)->minutes();
    $this->release->changeDate($preorder, $this->mario, now()->addDays(45)->toDateString(), 'Late boat.');
    $this->travel(1)->minutes();
    revised($this, [$line(30, ['unit_price' => '19000'])]);
    expect($preorder->refresh()->expected_at->toDateString())->toBe(now()->addDays(45)->toDateString());

    $this->release->arrived($preorder, $this->mario, ['width' => '3', 'length' => '2', 'thickness' => '20']);
    revised($this, [$line(31, ['unit_price' => '20000'])]);
    expect(($this->held)($wall))->toBe(3.0)
        ->and($wall->preorders()->whereNull('arrived_at')->exists())->toBeFalse()
        ->and($this->inquiry->status)->toBe(InquiryStatus::PreparingMaterials);
});

test('a revision that drops the last preorder moves the order on from Sourcing', function () {
    ($this->slabs)($this->taj, 2);
    $wall = ($this->itemOf)($this->inquiry, ($this->stone)('Prisma Onyx'), 1);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity), ($this->line)($wall, ['is_preorder' => true, 'expected_on' => now()->addDays(10)->toDateString()])]]);
    ($this->toRelease)();
    expect($this->inquiry->status)->toBe(InquiryStatus::Sourcing);

    revised($this, [($this->line)($this->vanity)]);
    expect($this->inquiry->status)->toBe(InquiryStatus::PreparingMaterials)
        ->and($this->mario->notifications()->where('type', 'job_order.updated')->count())->toBe(1);

    $ids = collect(StockLevels::forInquiryItems([$this->vanity->id]))->pluck('stock_item_id')->all();
    $this->release->releaseSlabs($this->inquiry, $this->vanity, $ids, $this->mario);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);
});

test('a count covers what is held too, and a held slab that is gone is replaced or reported', function () {
    $pebbles = ($this->stone)('River Pebbles', 'Diameter 2–5 cm');
    $row = ($this->counted)($pebbles, '10');
    $slabs = ($this->slabs)($this->taj, 3);
    $floor = ($this->itemOf)($this->inquiry, $pebbles, 1);
    $this->stock->record($row, StockMovementType::Reserved, 4, $this->mario, 'Held for the order.', $floor);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($floor, ['quantity' => '4']), ($this->line)($this->vanity)]]);
    ($this->toRelease)();
    $this->actingAs($this->mario);

    $this->post(route('supply.inventory.count', $row), ['counted' => '10', 'reason' => 'Same.'])->assertInertiaFlash('toast.message', 'The count matches the stock, so nothing changes.');
    $this->post(route('supply.inventory.count', $row), ['counted' => '9', 'reason' => 'One less.']);
    expect(StockLevels::available([$row->id])[$row->id])->toBe(5.0)->and(($this->held)($floor))->toBe(4.0);

    // The third slab takes the place of a lost one. Then there is none left.
    $this->post(route('supply.inventory.count', $slabs[0]), ['counted' => '0', 'reason' => 'Not on the rack.']);
    expect(($this->held)($this->vanity))->toBe(2.0)
        ->and($this->paolo->notifications()->where('type', 'stock.short')->count())->toBe(0);
    $this->post(route('supply.inventory.damaged', $slabs[1]), ['reason' => 'It fell.']);
    expect(($this->held)($this->vanity))->toBe(1.0)
        ->and($this->paolo->notifications()->where('type', 'stock.short')->count())->toBe(1);

    // The lost slab turned up.
    $this->post(route('supply.inventory.count', $slabs[0]), ['counted' => '1', 'reason' => 'Behind the rack.']);
    expect(StockLevels::available([$slabs[0]->id])[$slabs[0]->id])->toBe(1.0);
    $this->post(route('supply.inventory.count', $slabs[1]), ['counted' => '1', 'reason' => 'Oops.'])->assertInertiaFlash('toast.type', 'error');
});

test('stone and supplies the order needs no more come back', function () {
    $slabs = ($this->slabs)($this->taj, 2);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    ($this->toRelease)();
    $this->release->releaseSlabs($this->inquiry, $this->vanity, $slabs->pluck('id')->all(), $this->mario);
    $this->actingAs($this->mario);
    $back = ['item_id' => $this->vanity->id, 'stock_item_id' => $slabs[0]->id, 'quantity' => 1];
    $this->post(route('supply.releases.take-back-stone', $this->inquiry), $back)->assertSessionHasErrors(['quantity' => 'The order still needs it.']);

    $this->vanity->update(['quantity' => 1]);
    revised($this, [($this->line)($this->vanity, ['quantity' => '5.7'])]);
    $this->get(route('supply.releases'))->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 1)
        ->where('waiting.0.amount', '1 material to take back')
        ->where('order.projects.0.lines.0.extra', 1));

    $this->post(route('supply.releases.take-back-stone', $this->inquiry), $back)->assertSessionHasNoErrors()->assertRedirect(route('supply.releases.show', $this->inquiry));
    expect(StockLevels::available([$slabs[0]->id])[$slabs[0]->id])->toBe(1.0)->and(($this->out)($this->vanity))->toBe(1.0);
    $this->get(route('supply.releases'))->assertInertia(fn (Assert $page) => $page->has('waiting', 0));

    // The installers lowered a supply that already went out.
    $grout = $this->stock->newSupply($this->mario, 'Grout', null);
    $this->stock->addQuantity($grout, $this->mario, ['quantity' => '5']);
    $supply = ProjectSupply::query()->create(['inquiry_project_id' => $this->project->id, 'product_id' => $grout->id, 'quantity' => '4', 'added_by' => $this->mario->id, 'created_at' => now()]);
    $this->release->releaseSupply($this->inquiry, $supply, $this->mario);
    $supply->update(['quantity' => '1']);
    $this->get(route('supply.releases'))->assertInertia(fn (Assert $page) => $page->where('order.box.note', 'Grout'));
});

test('stone taken out of the order still shows until it is back', function () {
    $slabs = ($this->slabs)($this->taj, 2);
    $wall = ($this->itemOf)($this->inquiry, ($this->stone)('Prisma Onyx'), 1);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity), ($this->line)($wall)]]);
    ($this->toRelease)();
    $this->release->releaseSlabs($this->inquiry, $this->vanity, $slabs->pluck('id')->all(), $this->mario);
    revised($this, [($this->line)($wall)]);

    $this->actingAs($this->mario)->get(route('supply.releases.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('order.projects.0.lines.1.need', 'Not in the order now')
        ->where('order.projects.0.lines.1.extra', 2)
        ->has('order.projects.0.lines.1.released', 2));
});

test('a stopped order is not offered for release, and a finished one holds nothing', function () {
    ($this->slabs)($this->taj, 2);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    ($this->toRelease)();
    $this->inquiry->update(['status' => InquiryStatus::OnHold]);

    $this->actingAs($this->mario)->get(route('supply.releases'))->assertInertia(fn (Assert $page) => $page->has('waiting', 0));
    $this->get(route('supply.releases.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('order.kind.label', 'On hold')
        ->where('order.can_release', false)
        ->where('order.can_correct', false));

    app(InquiryService::class)->changeStatus($this->inquiry, InquiryStatus::Completed, $this->mario);
    expect(($this->held)($this->vanity))->toBe(0.0);
    $this->get(route('supply.releases'))->assertInertia(fn (Assert $page) => $page->has('waiting', 0));
});

test('damage can be reported while a revision is open, and the same return never counts twice', function () {
    $slabs = ($this->slabs)($this->taj, 3);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    ($this->toRelease)();
    $this->release->releaseSlabs($this->inquiry, $this->vanity, [$slabs[0]->id, $slabs[1]->id], $this->mario);
    offeredFor($this->inquiry->refresh(), $this->paolo, ['items' => [($this->line)($this->vanity, ['unit_price' => '17000'])]]);
    $this->release->damaged($this->inquiry->refresh(), $this->vanity, $slabs[1], 1, 'It cracked.', $this->mario, null);
    expect(($this->held)($this->vanity))->toBe(1.0);

    $refunds = app(RefundService::class);
    $refunds->decide($refunds->request($this->inquiry->refresh(), $this->paolo, 0, 'Moving.'), staff(Role::Owner), RefundDecision::Approved);
    $row = ['inquiry_item_id' => $this->vanity->id, 'stock_item_id' => $slabs[0]->id, 'back' => 1, 'damaged' => 0];
    $this->actingAs($this->mario)->post(route('supply.returns.store', $this->inquiry), ['stone' => [$row, $row]])->assertInertiaFlash('toast.type', 'error');
    expect(StockLevels::available([$slabs[0]->id])[$slabs[0]->id])->toBe(0.0)
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::ForRefund);
});

test('stone another order takes while this one waits for it is short, and the payment goes on', function () {
    ($this->slabs)($this->taj);
    $this->vanity->update(['quantity' => 1]);
    $other = qualifiedFor($this->paolo, 'Marco Reyes');
    $theirs = ($this->itemOf)($other, $this->taj, 1);
    $isTaken = false;
    // What the other payment saved shows only once this one has the lock.
    DB::listen(function (QueryExecuted $query) use (&$isTaken, $theirs): void {
        if (! $isTaken && str_contains($query->sql, '"stock_items"') && str_ends_with($query->sql, 'for update')) {
            $isTaken = true;
            $this->stock->record(StockItem::query()->sole(), StockMovementType::Reserved, 1, $this->mario, 'Held first.', $theirs);
        }
    });

    expect($this->stock->hold($this->vanity, 1, $this->mario, 'Held for the order.'))->toBe(1.0)
        ->and($isTaken)->toBeTrue()
        ->and(($this->held)($theirs))->toBe(1.0)
        ->and(($this->held)($this->vanity))->toBe(0.0);
});

test('an old preorder of furniture does not keep an order at Sourcing', function () {
    $chair = Product::query()->create(['type' => ProductType::Furniture, 'name' => 'Lounge chair', 'slug' => 'lounge-chair']);
    $item = ($this->itemOf)($this->inquiry, $chair, 1);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($item)]]);
    ($this->toRelease)();
    $preorder = $item->preorders()->create(['quantity' => 1, 'ordered_at' => now(), 'expected_at' => now()->subDay()]);
    $this->inquiry->update(['status' => InquiryStatus::Sourcing]);

    expect(app(SupplyWork::class)->waitingPreorders()->exists())->toBeFalse();
    $this->actingAs($this->mario)->get(route('supply.releases.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page->where('order.can_confirm', true));
    $this->post(route('supply.releases.confirm', $this->inquiry))->assertSessionHasNoErrors();

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted)
        ->and($this->inquiry->statusHistory()->where('reason', 'It waits for no preorder now.')->exists())->toBeTrue()
        ->and($preorder->refresh()->arrived_at)->toBeNull();
});

test('the migration turns a waiting preorder counted by its unit into pieces', function () {
    $pebbles = ($this->stone)('River Pebbles', 'Diameter 2–5 cm');
    $preorder = fn (InquiryItem $item, array $more = []): Preorder => $item->preorders()->create(['quantity' => '12.5', 'ordered_at' => now(), ...$more]);
    $waiting = $preorder(($this->itemOf)($this->inquiry, $pebbles, 3));
    $none = $preorder(($this->itemOf)($this->inquiry, $pebbles, 0));
    $arrived = $preorder(($this->itemOf)($this->inquiry, $pebbles, 3), ['arrived_at' => now()]);
    $slab = $preorder($this->vanity);
    $started = ($this->itemOf)($this->inquiry, $pebbles, 3);
    $this->stock->record(($this->counted)($pebbles, '5'), StockMovementType::Reserved, 5, $this->mario, 'Held.', $started);
    $rest = $preorder($started);

    $migration = require database_path('migrations/2026_12_28_000001_keep_every_stone_as_one_piece.php');
    // A later one took off a column it adds.
    (require database_path('migrations/2026_12_29_000001_show_new_stock_without_a_check.php'))->down();
    $migration->down();
    $migration->up();

    expect(array_map(fn (Preorder $one): string => $one->refresh()->quantity, [$waiting, $none, $arrived, $slab, $rest]))->toBe(['3.00', '1.00', '12.50', '12.50', '12.50']);
});

test('a revision of a line priced by the piece changes how many the order holds, waits for and gives back', function () {
    ($this->slabs)($this->taj, 5);
    $wall = ($this->itemOf)($this->inquiry, ($this->stone)('Prisma Onyx'), 1);
    $lines = fn (string $slabs, string $onyx): array => [
        ($this->line)($this->vanity, ['unit' => 'pc', 'quantity' => $slabs]),
        ($this->line)($wall, ['unit' => 'pc', 'quantity' => $onyx, 'is_preorder' => true, 'expected_on' => now()->addDays(10)->toDateString()]),
    ];
    acceptedFor($this->inquiry, $this->paolo, ['items' => $lines('2', '1')]);
    ($this->toRelease)();
    // The larger initial payment has to come in before more stock is held.
    revised($this, $lines('2.5', '3'));
    paidBy($this->inquiry, $this->carla);
    $this->inquiry->refresh();
    expect(($this->held)($this->vanity))->toBe(3.0)
        ->and($wall->preorders()->sole()->quantity)->toBe('3.00');

    $ids = collect(StockLevels::forInquiryItems([$this->vanity->id]))->pluck('stock_item_id')->all();
    $this->release->releaseSlabs($this->inquiry, $this->vanity, $ids, $this->mario);
    revised($this, $lines('2', '3'));
    expect(MaterialReleaseService::extraStone($this->inquiry->load(MaterialReleaseService::LOAD)))->toBe([$this->vanity->id => 1.0]);
    $this->actingAs($this->mario)->get(route('supply.releases.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('order.projects.0.lines.0.need', '2 slabs')
        ->where('order.projects.0.lines.0.extra', 1));

    // Any other unit goes by what the inquiry asks for.
    expect(StockService::need($this->vanity, new QuotationItem(['unit' => 'sqm', 'quantity' => '11.4']), false))->toBe(2.0)
        ->and(StockService::need($this->vanity, null, false))->toBe(2.0);
});

test('a replacement on its way does not stop the approval of a revision', function () {
    $slab = ($this->slabs)($this->taj)->sole();
    $this->vanity->update(['quantity' => 1]);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    ($this->toRelease)();
    $this->release->releaseSlabs($this->inquiry, $this->vanity, [$slab->id], $this->mario);
    $this->release->damaged($this->inquiry->refresh(), $this->vanity, $slab, 1, 'It cracked.', $this->mario, now()->addDays(14)->toDateString());

    revised($this, [($this->line)($this->vanity, ['unit_price' => '19000'])]);
    expect($this->vanity->preorders()->sole()->quantity)->toBe('1.00');

    // The Project Coordinator plans around it, so they hear when its date moves.
    $ana = staff(Role::ProjectCoordinator, 'Ana Cruz');
    $this->release->changeDate($this->vanity->preorders()->sole(), $this->mario, now()->addDays(20)->toDateString(), 'Late boat.');
    expect($ana->notifications()->where('type', 'preorder.date_changed')->sole()->data['body'])->toBe('Late boat.');
});

test('the date Supply Operations gave a preorder goes into the next revision and the job order', function () {
    $wall = ($this->itemOf)($this->inquiry, ($this->stone)('Prisma Onyx'), 1);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($wall, ['is_preorder' => true, 'expected_on' => now()->addDays(10)->toDateString()])]]);
    ($this->toRelease)();
    $ana = staff(Role::ProjectCoordinator, 'Ana Cruz');
    $preorder = $wall->preorders()->sole();
    $stock = fn (string $note, ?string $latest) => $this->actingAs($this->dennis)->get(route('operations.job-orders.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('job_order.projects.0.lines.0.stock.note', $note)
        ->where('job_order.site.preorder', $latest));
    $this->travel(1)->minutes();
    $this->release->changeDate($preorder, $this->mario, now()->addDays(20)->toDateString(), 'Late boat.');
    $day = now()->addDays(20);
    $stock('Arrives '.$day->format('M j, Y'), $day->format('M j, Y'));
    expect($ana->notifications()->count())->toBe(0);

    $this->travel(1)->minutes();
    $revision = app(QuotationService::class)->open($this->inquiry->refresh(), $this->paolo, 'The price changed.');
    expect($revision->items()->where('inquiry_item_id', $wall->id)->sole()->expected_on->toDateString())->toBe($day->toDateString());

    // One more change while the revision is being decided is newer than the date in it.
    $this->travel(1)->minutes();
    $this->release->changeDate($preorder, $this->mario, now()->addDays(25)->toDateString(), 'Later boat.');
    revised($this, [($this->line)($wall, ['is_preorder' => true, 'expected_on' => $day->toDateString()])]);
    expect($preorder->refresh()->expected_at->toDateString())->toBe(now()->addDays(25)->toDateString());

    $this->release->arrived($preorder, $this->mario, ['width' => '3.02', 'length' => '1.91', 'thickness' => '20']);
    $stock('Arrived '.LocalTime::now()->format('M j, Y'), null);
});

test('Supply Operations gets a link only to an order it can open', function () {
    $notifier = app(WorkNotifier::class);
    expect($notifier->inquiryUrl($this->mario, $this->inquiry))->toBeNull();

    ($this->slabs)($this->taj, 2);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    paidBy($this->inquiry, $this->carla);
    expect($notifier->inquiryUrl($this->mario, $this->inquiry->refresh()))->toBe(route('supply.inquiries.show', $this->inquiry, absolute: false));
    $this->actingAs($this->mario)->get(route('supply.inquiries.show', $this->inquiry))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('histories.inventory', 'Inventory'));
});

test('a revision that raises the initial payment holds the release until it is paid', function () {
    ($this->slabs)($this->taj, 2);
    $wall = ($this->itemOf)($this->inquiry, ($this->stone)('Prisma Onyx'), 1);
    $one = fn (string $price): array => ($this->line)($this->vanity, ['unit' => 'pc', 'quantity' => '1', 'unit_price' => $price]);
    $onyx = ($this->line)($wall, ['unit' => 'pc', 'quantity' => '1', 'is_preorder' => true, 'expected_on' => now()->addDays(10)->toDateString()]);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [$one('18000')]]);
    ($this->toRelease)();
    $unpaid = 'more of the initial payment first.';

    // The preorder only starts with the payment, which makes the order Sourcing.
    revised($this, [$one('18000'), $onyx]);
    $slab = collect(StockLevels::forInquiryItems([$this->vanity->id]))->sole()['stock_item_id'];
    expect($this->inquiry->status)->toBe(InquiryStatus::PreparingMaterials)
        ->and(fn () => $this->release->releaseSlabs($this->inquiry, $this->vanity, [$slab], $this->mario))->toThrow($unpaid);
    $asked = $this->inquiry->replicate()->setRelations([])->forceFill(['id' => $this->inquiry->id, 'status' => InquiryStatus::AssigningInstallers]);
    expect(InstallerService::blocker($asked->load(InstallerService::LOAD)))->toContain($unpaid);
    paidBy($this->inquiry, $this->carla);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Sourcing);

    // Damage and an arrival are recorded while the next one is unpaid.
    $this->release->releaseSlabs($this->inquiry, $this->vanity, [$slab], $this->mario);
    revised($this, [$one('90000'), $onyx]);
    $this->release->damaged($this->inquiry, $this->vanity, StockItem::query()->findOrFail($slab), 1, 'It cracked.', $this->mario, null);
    $this->release->arrived($wall->preorders()->sole(), $this->mario, ['width' => '3.02', 'length' => '1.91', 'thickness' => '20']);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials)
        ->and(($this->held)($wall))->toBe(1.0);
    paidBy($this->inquiry, $this->carla);
    $next = collect(StockLevels::forInquiryItems([$this->vanity->id]))->firstWhere('reserved', '>', 0)['stock_item_id'];
    $this->release->releaseSlabs($this->inquiry, $this->vanity, [$next], $this->mario);

    // Without the onyx nothing is left to release, and the payment is all it waits for.
    revised($this, [$one('180000')]);
    expect($this->inquiry->status)->toBe(InquiryStatus::PreparingMaterials);
    paidBy($this->inquiry, $this->carla);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);
});

test('a tool that came back after the release is not asked for again', function () {
    acceptedFor($this->inquiry, $this->paolo, ['items' => [['inquiry_project_id' => $this->project->id, 'name' => 'Labor', 'unit' => 'pc', 'quantity' => '1', 'unit_price' => '5000']]]);
    ($this->toRelease)();
    $saw = $this->stock->newSupply($this->mario, 'Wet saw', null);
    $this->stock->addQuantity($saw, $this->mario, ['quantity' => '9']);
    $supply = ProjectSupply::query()->create(['inquiry_project_id' => $this->project->id, 'product_id' => $saw->id, 'quantity' => '3', 'added_by' => $this->mario->id, 'created_at' => now()]);
    $other = ProjectSupply::query()->create(['inquiry_project_id' => $this->project->id, 'product_id' => $saw->id, 'quantity' => '1', 'added_by' => $this->mario->id, 'created_at' => now()]);
    $waits = fn (): bool => app(SupplyWork::class)->waiting()->whereKey($this->inquiry->id)->exists();
    $left = fn (): array => MaterialReleaseService::outstanding($this->inquiry->refresh()->load(MaterialReleaseService::LOAD));

    // Before everything is out, what comes back still has to go out.
    $this->release->releaseSupply($this->inquiry, $supply, $this->mario);
    $this->release->takeBack($this->inquiry, $supply, 1, $this->mario);
    expect($supply->refresh()->stillNeeded())->toBe(3.0);
    $this->release->releaseSupply($this->inquiry, $supply, $this->mario);
    $this->release->releaseSupply($this->inquiry, $other, $this->mario);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);

    $this->release->takeBack($this->inquiry, $supply, 2, $this->mario);
    expect($supply->refresh()->stillNeeded())->toBe(1.0)
        ->and($left())->toBe([])->and($waits())->toBeFalse()
        ->and(fn () => $this->release->releaseSupply($this->inquiry, $supply, $this->mario))->toThrow('Wet saw is already released.');

    // The list can ask for more again, and what it no longer needs comes back first.
    $this->project->update(['service_id' => Service::query()->where('fulfillment', Fulfillment::Installed)->value('id')]);
    $this->inquiry->statusHistory()->create(['status' => InquiryStatus::AssigningInstallers, 'changed_at' => now()->subDay()]);
    $installers = app(InstallerService::class);
    $installers->assign($this->inquiry, Installer::create(['name' => 'Ramon Cruz', 'phone' => null]), $this->dennis);
    $installers->check($this->inquiry, $this->project, true, $this->dennis);
    $change = function (string $quantity) use ($installers, $supply, $saw): string {
        $installers->updateSupply($this->inquiry, $supply->refresh(), $saw, $quantity, $this->dennis, 'The plan changed.');

        return $supply->refresh()->came_back;
    };
    expect($change('2'))->toBe('1.00')->and($left())->toBe([]);
    expect($change('4'))->toBe('1.00')->and($left())->toBe(['Wet saw is not released'])->and($waits())->toBeTrue();
    $this->release->releaseSupply($this->inquiry, $supply, $this->mario);
    expect($change('2'))->toBe('0.00')->and(app(SupplyWork::class)->toTakeBack()->exists())->toBeTrue();
    $this->release->takeBack($this->inquiry, $supply, 2, $this->mario);
    expect($supply->refresh()->came_back)->toBe('1.00')->and($left())->toBe([])->and($waits())->toBeFalse();
});

test('stone that broke is replaced only as far as the order needs it', function () {
    $slabs = ($this->slabs)($this->taj, 3);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    ($this->toRelease)();
    $this->release->releaseSlabs($this->inquiry, $this->vanity, [$slabs[0]->id, $slabs[1]->id], $this->mario);
    $this->vanity->update(['quantity' => 1]);
    revised($this, [($this->line)($this->vanity, ['quantity' => '5.7'])]);

    $this->release->damaged($this->inquiry, $this->vanity, $slabs[0], 1, 'It cracked.', $this->mario, null);
    expect(($this->held)($this->vanity))->toBe(0.0)
        ->and(AuditLog::query()->where('event', 'stock.damaged')->sole()->values()->where('field', 'replacement')->value('new_value'))->toBe('Not needed');

    // The last one is needed, and its replacement already on order is enough.
    $this->vanity->preorders()->create(['quantity' => 1, 'ordered_at' => now(), 'expected_at' => now()->addDays(9)]);
    $this->release->damaged($this->inquiry, $this->vanity, $slabs[1], 1, 'It cracked too.', $this->mario, null);
    expect(($this->held)($this->vanity))->toBe(0.0)->and($this->vanity->preorders()->count())->toBe(1);
});

test('a cancelled order with returns to check gives nothing back one by one', function () {
    $slabs = ($this->slabs)($this->taj, 2);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    ($this->toRelease)();
    $grout = $this->stock->newSupply($this->mario, 'Grout', null);
    $this->stock->addQuantity($grout, $this->mario, ['quantity' => '2']);
    $supply = ProjectSupply::query()->create(['inquiry_project_id' => $this->project->id, 'product_id' => $grout->id, 'quantity' => '2', 'added_by' => $this->mario->id, 'created_at' => now()]);
    $this->release->releaseSupply($this->inquiry, $supply, $this->mario);
    $this->release->releaseSlabs($this->inquiry, $this->vanity, [$slabs[0]->id], $this->mario);
    $refunds = app(RefundService::class);
    $refunds->decide($refunds->request($this->inquiry->refresh(), $this->paolo, 0, 'Moving.'), staff(Role::Owner), RefundDecision::Approved);

    expect(fn () => $this->release->takeBack($this->inquiry, $supply, 2, $this->mario))->toThrow('Check its returns instead.')
        ->and(fn () => $this->release->takeBackStone($this->inquiry, $this->vanity, $slabs[0], 1, $this->mario))->toThrow('Check its returns instead.');

    // A slab is one piece, so half of it cannot come back.
    $row = ['inquiry_item_id' => $this->vanity->id, 'stock_item_id' => $slabs[0]->id];
    $this->actingAs($this->mario)->post(route('supply.returns.store', $this->inquiry), ['stone' => [[...$row, 'back' => 0.5, 'damaged' => 0.5]]])->assertInertiaFlash('toast.type', 'error');
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::ForRefund);
    $this->post(route('supply.returns.store', $this->inquiry), ['stone' => [[...$row, 'back' => 1, 'damaged' => 0]]]);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Cancelled);
});

test('an order past its release that needs stone nobody holds stays in the queue', function () {
    $slabs = ($this->slabs)($this->taj, 2);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    ($this->toRelease)();
    $this->release->releaseSlabs($this->inquiry, $this->vanity, $slabs->pluck('id')->all(), $this->mario);
    $waits = fn (): bool => app(SupplyWork::class)->stoneLeft()->whereKey($this->inquiry->id)->exists();
    expect($waits())->toBeFalse();

    $this->release->damaged($this->inquiry->refresh(), $this->vanity, $slabs[0], 1, 'It cracked.', $this->mario, now()->addDays(9)->toDateString());
    expect($waits())->toBeFalse();
    $this->vanity->preorders()->delete();
    expect($waits())->toBeTrue();
});

test('part of a preorder can arrive, and the rest still waits', function () {
    $wall = ($this->itemOf)($this->inquiry, ($this->stone)('Prisma Onyx'), 3);
    $line = ($this->line)($wall, ['is_preorder' => true, 'expected_on' => now()->addDays(10)->toDateString()]);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [$line]]);
    ($this->toRelease)();
    $preorder = $wall->preorders()->sole();
    $size = ['width' => '3.02', 'length' => '1.91', 'thickness' => '20'];
    $this->actingAs($this->mario);
    $locks = [];
    DB::listen(function (QueryExecuted $query) use (&$locks): void {
        if (str_ends_with($query->sql, 'for update')) {
            $locks[] = $query->sql;
        }
    });

    $this->post(route('supply.preorders.arrived', $preorder), [...$size, 'count' => 4])->assertSessionHasErrors(['count' => 'Up to 3 can arrive.']);
    // The order is locked first, as a payment does.
    expect($locks[0])->toContain('"inquiries"')->and($locks[1])->toContain('"preorders"');

    $this->post(route('supply.preorders.arrived', $preorder), [...$size, 'width' => '3.05', 'count' => 2])->assertSessionHasErrors(['width' => 'Choose a size from the list.']);
    $this->post(route('supply.preorders.arrived', $preorder), [...$size, 'count' => 2])->assertSessionHasNoErrors();
    expect(($this->held)($wall))->toBe(2.0)
        ->and($preorder->refresh()->quantity)->toBe('1.00')
        ->and($preorder->arrived_at)->toBeNull()
        ->and($wall->preorders()->whereNotNull('arrived_at')->sole()->quantity)->toBe('2.00')
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::Sourcing);

    // What arrived can go out, and a revision keeps both parts.
    revised($this, [[...$line, 'unit_price' => '17000']]);
    expect(($this->held)($wall))->toBe(2.0)->and($preorder->refresh()->quantity)->toBe('1.00');
    $this->release->releaseSlabs($this->inquiry, $wall, collect(StockLevels::forInquiryItems([$wall->id]))->pluck('stock_item_id')->all(), $this->mario);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Sourcing);

    $this->post(route('supply.preorders.arrived', $preorder), $size)->assertSessionHasNoErrors();
    expect(($this->held)($wall))->toBe(1.0)->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials);
});

test('a slab that does not fit the order is refused, but one already held goes out', function () {
    $slabs = ($this->slabs)($this->taj, 2);
    $small = ($this->slabs)($this->taj, 1, ['width' => '1', 'length' => '1'])->sole();
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity)]]);
    ($this->toRelease)();

    expect(fn () => $this->release->releaseSlabs($this->inquiry, $this->vanity, [$small->id], $this->mario))->toThrow("{$small->title()} does not fit this order.");
    $slabs[0]->update(['width' => '1']);
    $this->release->releaseSlabs($this->inquiry, $this->vanity, $slabs->pluck('id')->all(), $this->mario);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);
});

test('an initial payment that bounced frees the stock, and holds it again once it is corrected', function () {
    $slabs = ($this->slabs)($this->taj, 2);
    $wall = ($this->itemOf)($this->inquiry, ($this->stone)('Prisma Onyx'), 1);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [($this->line)($this->vanity), ($this->line)($wall, ['is_preorder' => true, 'expected_on' => now()->addDays(10)->toDateString()])]]);
    $check = paidBy($this->inquiry, $this->carla);
    expect(($this->held)($this->vanity))->toBe(2.0)->and($wall->preorders()->count())->toBe(1);
    $payments = app(PaymentService::class);
    $fix = fn (Payment $payment, int $amount): Payment => $payments->correct($payment, $this->carla, ['amount' => $amount, 'reference_number' => 'CHK-1', 'received_on' => LocalTime::now()->format('Y-m-d'), 'reason' => 'Checked with the bank.']);

    $bounced = $fix($check, 0);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::AwaitingPayment)
        ->and(($this->held)($this->vanity))->toBe(0.0)
        ->and(array_sum(StockLevels::available($slabs->pluck('id')->all())))->toBe(2.0)
        ->and($wall->preorders()->count())->toBe(0);

    $fix($bounced, Money::centavos($check->amount));
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PartiallyPaid)
        ->and(($this->held)($this->vanity))->toBe(2.0)
        ->and($wall->preorders()->count())->toBe(1);
});
