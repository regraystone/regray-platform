<?php

use App\Enums\InquiryStatus;
use App\Enums\ProductType;
use App\Enums\Role;
use App\Models\InquiryItem;
use App\Models\Product;
use App\Models\StoneType;
use App\Services\JobOrderService;
use App\Services\MaterialReleaseService;
use App\Services\OrderVerificationService;
use App\Services\StockService;
use App\Services\WaitingWorkReminder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->mario = staff(Role::SupplyOperations, 'Mario Pascual');

    $type = StoneType::query()->create(['slug' => 'quartzite-test', 'name' => 'Quartzite', 'description' => 'Hard and bright.']);
    $this->taj = Product::query()->create(['type' => ProductType::Stone, 'name' => 'Taj Mahal', 'slug' => 'taj-mahal']);
    $this->taj->stone()->create(['stone_type_id' => $type->id, 'origin' => 'Brazil']);

    $this->inquiry = qualifiedFor($this->paolo, 'Liza Santos');
    $this->item = InquiryItem::query()->create([
        'inquiry_project_id' => $this->inquiry->projects->first()->id, 'position' => 1, 'product_id' => $this->taj->id,
        'width' => '302', 'length' => '191', 'size_unit' => 'cm', 'thickness' => '20', 'thickness_unit' => 'mm', 'quantity' => 1,
    ]);

    // Paid, checked and its job order out, so it waits for its materials.
    $this->toRelease = function (array $line = []): void {
        acceptedFor($this->inquiry, $this->paolo, ['items' => [[
            'inquiry_project_id' => $this->item->inquiry_project_id, 'inquiry_item_id' => $this->item->id,
            'name' => 'Taj Mahal', 'unit' => 'sqm', 'quantity' => '5.7', 'unit_price' => '18000', ...$line,
        ]]]);
        paidBy($this->inquiry, staff(Role::Accounting, 'Carla Mendoza'));
        app(OrderVerificationService::class)->approve($this->inquiry->refresh(), staff(Role::RecordsCoordinator, 'Tess Aquino'), null);
        app(JobOrderService::class)->save($this->inquiry->refresh(), staff(Role::OperationsCoordinator, 'Dennis Ocampo'), [], UploadedFile::fake()->create('JO.pdf', 40, 'application/pdf'), true);
        $this->inquiry->refresh();
    };
    $this->reminded = fn ($user, string $kind): int => $user->notifications()->where('type', $kind)->count();
});

test('an order waiting a day for its materials reminds Supply Operations once', function () {
    app(StockService::class)->addPiece($this->taj, $this->mario, ['width' => '3.02', 'length' => '1.91', 'thickness' => '20']);
    ($this->toRelease)();
    $reminder = app(WaitingWorkReminder::class);

    $reminder->send();
    expect(($this->reminded)($this->mario, 'reminder.release'))->toBe(0);

    $this->travel(25)->hours();
    $reminder->send();
    $reminder->send();
    expect(($this->reminded)($this->mario, 'reminder.release'))->toBe(1);
});

test('a late preorder reminds Supply Operations and Sales once for each date', function () {
    ($this->toRelease)(['is_preorder' => true, 'expected_on' => now()->addDays(10)->toDateString()]);
    expect($this->inquiry->status)->toBe(InquiryStatus::Sourcing);
    $reminder = app(WaitingWorkReminder::class);

    $this->travel(9)->days();
    $reminder->send();
    expect(($this->reminded)($this->mario, 'reminder.preorder'))->toBe(0);

    $this->travel(3)->days();
    $reminder->send();
    $reminder->send();
    expect(($this->reminded)($this->mario, 'reminder.preorder'))->toBe(1)
        ->and(($this->reminded)($this->paolo, 'reminder.preorder'))->toBe(1)
        // Nothing can be released yet.
        ->and(($this->reminded)($this->mario, 'reminder.release'))->toBe(0);

    app(MaterialReleaseService::class)->changeDate($this->item->preorders()->sole(), $this->mario, now()->addDays(5)->toDateString(), 'The boat is late.');
    $reminder->send();
    expect(($this->reminded)($this->mario, 'reminder.preorder'))->toBe(1);

    $this->travel(7)->days();
    $reminder->send();
    expect(($this->reminded)($this->mario, 'reminder.preorder'))->toBe(2)
        ->and(($this->reminded)($this->paolo, 'reminder.preorder'))->toBe(2);
});
