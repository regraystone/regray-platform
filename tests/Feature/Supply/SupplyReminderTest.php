<?php

use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Enums\ProductType;
use App\Enums\RefundDecision;
use App\Enums\RefundType;
use App\Enums\Role;
use App\Models\InquiryItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProjectSupply;
use App\Models\StoneType;
use App\Services\AuditLogger;
use App\Services\InquiryService;
use App\Services\JobOrderService;
use App\Services\MaterialReleaseService;
use App\Services\OrderVerificationService;
use App\Services\RefundService;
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

test('an order that waits for a stone again reminds Supply Operations again once it is back', function () {
    app(StockService::class)->addPiece($this->taj, $this->mario, ['width' => '3.02', 'length' => '1.91', 'thickness' => '20']);
    ($this->toRelease)();
    $reminder = app(WaitingWorkReminder::class);
    $this->travel(25)->hours();
    $reminder->send();

    $inquiries = app(InquiryService::class);
    $inquiries->changeStatus($this->inquiry, InquiryStatus::Sourcing, null, 'Waiting for Taj Mahal to arrive.');
    $this->travel(2)->days();
    $inquiries->changeStatus($this->inquiry, InquiryStatus::PreparingMaterials, null, 'Every preorder arrived.');
    $reminder->send();
    expect(($this->reminded)($this->mario, 'reminder.release'))->toBe(1);

    $this->travel(25)->hours();
    $reminder->send();
    $reminder->send();
    expect(($this->reminded)($this->mario, 'reminder.release'))->toBe(2);
});

test('materials to release or take back after the first release remind Supply Operations once for each change', function () {
    $stock = app(StockService::class);
    $release = app(MaterialReleaseService::class);
    $slab = $stock->addPiece($this->taj, $this->mario, ['width' => '3.02', 'length' => '1.91', 'thickness' => '20']);
    ($this->toRelease)();
    $release->releaseSlabs($this->inquiry, $this->item, [$slab->id], $this->mario);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);
    $reminder = app(WaitingWorkReminder::class);
    $titles = fn (): array => $this->mario->notifications()->where('type', 'reminder.release')->get()->pluck('data.title')->sort()->values()->all();
    $audit = app(AuditLogger::class);
    $this->travel(3)->days();
    $reminder->send();
    expect($titles())->toBe([]);

    // The installers ask for more.
    $grout = $stock->newSupply($this->mario, 'Grout', null);
    $stock->addQuantity($grout, $this->mario, ['quantity' => '4']);
    $supply = ProjectSupply::query()->create(['inquiry_project_id' => $this->item->inquiry_project_id, 'product_id' => $grout->id, 'quantity' => '4', 'added_by' => $this->mario->id, 'created_at' => now()]);
    $audit->record($this->mario, 'supply.added', $this->inquiry);
    $reminder->send();
    expect($titles())->toBe([]);
    $this->travel(25)->hours();
    $reminder->send();
    $reminder->send();
    expect($titles())->toBe(["{$this->inquiry->reference} still has materials to release"]);

    // Then they need less of it.
    $release->releaseSupply($this->inquiry, $supply, $this->mario);
    $supply->update(['quantity' => 1]);
    $audit->record($this->mario, 'supply.changed', $this->inquiry);
    $reminder->send();
    expect($titles())->toHaveCount(1);
    $this->travel(25)->hours();
    $reminder->send();
    $reminder->send();
    expect($titles())->toBe(["{$this->inquiry->reference} still has materials to release", "{$this->inquiry->reference} still has materials to take back"]);

    // A slab that broke is replaced, and the new one waits.
    $release->takeBack($this->inquiry, $supply, 3, $this->mario);
    $stock->addPiece($this->taj, $this->mario, ['width' => '3.02', 'length' => '1.91', 'thickness' => '20']);
    $release->damaged($this->inquiry, $this->item, $slab, 1, 'It cracked.', $this->mario, null);
    $this->travel(25)->hours();
    $reminder->send();
    expect($titles())->toHaveCount(3);
});

test('returns of an order cancelled with no refund are reminded a day after the decision', function () {
    $slab = app(StockService::class)->addPiece($this->taj, $this->mario, ['width' => '3.02', 'length' => '1.91', 'thickness' => '20']);
    ($this->toRelease)();
    app(MaterialReleaseService::class)->releaseSlabs($this->inquiry, $this->item, [$slab->id], $this->mario);
    // Paid back long ago for a revision, which says nothing about these returns.
    $old = $this->inquiry->refresh()->acceptedQuotation()->refunds()->create(['type' => RefundType::Revision, 'amount' => '100.00', 'decision' => RefundDecision::Approved, 'decided_at' => now()]);
    $old->payments()->create(['payment_id' => Payment::query()->firstOrFail()->id, 'method' => PaymentMethod::BankTransfer, 'amount' => '100.00', 'paid_by' => $this->mario->id, 'paid_at' => now()]);
    $this->travel(5)->days();

    $refunds = app(RefundService::class);
    $refunds->decide($refunds->request($this->inquiry, $this->paolo, 0, 'Moving.'), staff(Role::Owner), RefundDecision::Approved);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::ForRefund);
    $reminder = app(WaitingWorkReminder::class);
    $reminder->send();
    expect(($this->reminded)($this->mario, 'reminder.returns'))->toBe(0);

    $this->travel(25)->hours();
    $reminder->send();
    $reminder->send();
    expect(($this->reminded)($this->mario, 'reminder.returns'))->toBe(1);

    // With no refund before it, there is no payment at all to time it from.
    $old->payments()->delete();
    $old->delete();
    $this->mario->notifications()->delete();
    $reminder->send();
    expect(($this->reminded)($this->mario, 'reminder.returns'))->toBe(1);
});
