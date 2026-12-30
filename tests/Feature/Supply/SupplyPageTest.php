<?php

use App\Enums\ProductType;
use App\Enums\Role;
use App\Models\Finish;
use App\Models\InquiryItem;
use App\Models\InquiryProject;
use App\Models\Product;
use App\Models\ProjectSupply;
use App\Models\StoneType;
use App\Services\JobOrderService;
use App\Services\MaterialReleaseService;
use App\Services\OrderVerificationService;
use App\Services\StockService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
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

    $this->type = StoneType::query()->create(['slug' => 'quartzite-test', 'name' => 'Quartzite', 'description' => 'Hard and bright.']);
    $this->taj = Product::query()->create(['type' => ProductType::Stone, 'name' => 'Taj Mahal', 'slug' => 'taj-mahal']);
    $this->taj->stone()->create(['stone_type_id' => $this->type->id, 'origin' => 'Brazil']);

    $this->inquiry = qualifiedFor($this->paolo, 'Liza Santos');
    $this->project = $this->inquiry->projects->first();
    $this->vanity = InquiryItem::query()->create([
        'inquiry_project_id' => $this->project->id, 'position' => 1, 'product_id' => $this->taj->id,
        'width' => '302', 'length' => '191', 'size_unit' => 'cm', 'thickness' => '20', 'thickness_unit' => 'mm', 'quantity' => 2,
    ]);
    $this->line = fn (array $more = []): array => [
        'inquiry_project_id' => $this->project->id, 'inquiry_item_id' => $this->vanity->id, 'name' => 'Taj Mahal',
        'unit' => 'sqm', 'quantity' => '11.4', 'unit_price' => '18000', ...$more,
    ];
    $this->slabs = fn (int $count) => Collection::times($count, fn () => $this->stock->addPiece($this->taj, $this->mario, ['width' => '3.02', 'length' => '1.91', 'thickness' => '20']));
    // Paid, checked and its job order out, with nothing to install.
    $this->toRelease = function (array $line): void {
        acceptedFor($this->inquiry, $this->paolo, ['items' => [$line]]);
        paidBy($this->inquiry, $this->carla);
        app(OrderVerificationService::class)->approve($this->inquiry->refresh(), $this->tess, null);
        app(JobOrderService::class)->save($this->inquiry->refresh(), $this->dennis, [], UploadedFile::fake()->create('JO.pdf', 40, 'application/pdf'), true);
        $this->inquiry->refresh();
    };
    $this->labor = ['inquiry_project_id' => $this->project->id, 'name' => 'Labor', 'unit' => 'pc', 'quantity' => '1', 'unit_price' => '5000'];
    $this->listed = fn (Product $product, string $quantity, ?InquiryProject $project = null): ProjectSupply => ProjectSupply::query()->create([
        'inquiry_project_id' => ($project ?? $this->project)->id, 'product_id' => $product->id, 'quantity' => $quantity, 'added_by' => $this->mario->id, 'created_at' => now(),
    ]);
    $this->order = fn (): array => $this->actingAs($this->mario)->get(route('supply.releases.show', $this->inquiry))->assertOk()->inertiaProps('order');
});

test('stock that covers one project shows the other one short', function () {
    ($this->toRelease)($this->labor);
    $grout = $this->stock->newSupply($this->mario, 'Grout', null);
    $this->stock->addQuantity($grout, $this->mario, ['quantity' => '4']);
    $second = $this->project->replicate()->fill(['name' => 'Kitchen', 'position' => 2]);
    $second->save();
    // The first one needs more than there is, so it takes nothing from the ones that can go out.
    $big = ($this->listed)($grout, '9');
    $fits = ($this->listed)($grout, '3', $second);
    $third = ($this->listed)($grout, '3', $second);

    $order = ($this->order)();
    $supplies = collect($order['projects'])->flatMap(fn (array $project): array => $project['supplies'])->keyBy('id');
    expect($supplies->map(fn (array $supply): string => $supply['state']['label'])->all())->toBe([$big->id => '8 short', $fits->id => 'To release', $third->id => '3 short'])
        ->and($supplies->pluck('product_id')->unique()->all())->toBe([$grout->id])
        ->and($order['can_release'])->toBeTrue();

    // The inquiry page lists what its progress counts.
    $this->get(route('supply.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('supply.progress', ['done' => 0, 'total' => 3])
        ->has('supply.lines', 3)
        ->where('supply.lines.1', ['key' => "supply-{$fits->id}", 'name' => 'Grout', 'project' => 'Kitchen', 'need' => '3 needed', 'state' => ['label' => 'To release', 'tone' => 'amber']]));

    $this->post(route('supply.releases.release', $this->inquiry), ['supplies' => [$fits->id]])->assertInertiaFlash('toast.type', 'success');
    expect(($this->order)()['can_release'])->toBeFalse();
});

test('a tool that came back is done', function () {
    ($this->toRelease)($this->labor);
    $saw = $this->stock->newSupply($this->mario, 'Wet saw', null);
    $this->stock->addQuantity($saw, $this->mario, ['quantity' => '2']);
    $supply = ($this->listed)($saw, '2');
    $this->release->releaseSupply($this->inquiry, $supply, $this->mario);
    $shown = function (): array {
        $order = ($this->order)();

        return [...collect($order['projects'][0]['supplies'][0])->only(['left', 'extra', 'out'])->all(), $order['projects'][0]['supplies'][0]['state']['label'], $order['kind']['label'], $order['progress']['done']];
    };

    $this->release->takeBack($this->inquiry, $supply, 1, $this->mario);
    expect($shown())->toEqual(['left' => 0, 'extra' => 0, 'out' => 1, 'Released', 'Released', 1]);
    $this->release->takeBack($this->inquiry, $supply, 1, $this->mario);
    expect($shown())->toEqual(['left' => 0, 'extra' => 0, 'out' => 0, 'Came back', 'Released', 1]);
});

test('a line tells what can replace a slab that breaks, also while a preorder waits', function () {
    $slabs = ($this->slabs)(3);
    ($this->toRelease)(($this->line)());
    $this->release->releaseSlabs($this->inquiry, $this->vanity, $slabs->take(2)->pluck('id')->all(), $this->mario);
    $line = fn (): array => ($this->order)()['projects'][0]['lines'][0];
    expect($line())->toMatchArray(['spare' => 1, 'surplus' => 0]);

    // One more is on order than is needed, so one that breaks needs no other.
    $preorder = $this->vanity->preorders()->create(['quantity' => 1, 'ordered_at' => now(), 'expected_at' => now()->addDays(9)]);
    expect($line())->toMatchArray(['spare' => 1, 'surplus' => 1]);

    // With three needed, that preorder is spoken for and nothing is offered, but the spare is still there.
    $this->vanity->update(['quantity' => 3]);
    expect($line())->toMatchArray(['options' => [], 'spare' => 1, 'surplus' => 0]);
    $preorder->update(['quantity' => 4]);
    expect($line()['preorders'][0])->toMatchArray(['quantity' => '4 slabs', 'count' => 4]);
});

test('a raised initial payment that is unpaid stops the release on the page', function () {
    ($this->slabs)(2);
    ($this->toRelease)(($this->line)());
    expect(($this->order)()['can_release'])->toBeTrue();

    acceptedFor($this->inquiry->refresh(), $this->paolo, ['items' => [($this->line)(['unit_price' => '90000'])]]);

    $order = ($this->order)();
    expect($order['blocker'])->toContain('more of the initial payment first.')
        ->and($order['can_release'])->toBeFalse();
});

test('a piece of a stone that is switched off still gets the finishes of its type', function () {
    $polished = Finish::query()->create(['name' => 'Polished']);
    $this->type->finishes()->attach([
        $polished->id => ['sort_order' => 0],
        Finish::query()->create(['name' => 'Old', 'is_active' => false])->id => ['sort_order' => 1],
    ]);
    ($this->slabs)(1);
    $this->taj->update(['is_active' => false]);

    $this->actingAs($this->mario)->get(route('supply.inventory'))->assertInertia(fn (Assert $page) => $page
        ->where('choices.stones.0.label', 'Taj Mahal (Hidden)')
        ->where('rows.0.finishes', [['value' => (string) $polished->id, 'label' => 'Polished']]));
});
