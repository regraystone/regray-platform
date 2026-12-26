<?php

namespace Database\Seeders;

use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Enums\ProductType;
use App\Enums\QuotationUnit;
use App\Models\Finish;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Installer;
use App\Models\Product;
use App\Models\Service;
use App\Models\StockItem;
use App\Models\User;
use App\Services\InstallerService;
use App\Services\JobOrderService;
use App\Services\OrderVerificationService;
use App\Services\StockService;

/**
 * Supply Operations' demo data, on top of the Installation demo: slabs,
 * other stone and supplies in the inventory, one supply running low, an
 * order with its stone held and waiting to be released, an order with only
 * supplies to release, and an order waiting at Sourcing for a preorder.
 * Never run in production.
 */
class SupplyDemoSeeder extends InstallationDemoSeeder
{
    /** Name, finish, width and length in metres, how many, rack. */
    private const array SLABS = [
        ['Taj Mahal (Polished)', 'Polished', '3.02', '1.91', 4, 'Rack A-01'],
        ['Calacatta', 'Polished', '3.20', '1.60', 3, 'Rack A-02'],
        ['Nero Marquina', 'Polished', '2.90', '1.80', 2, 'Rack B-01'],
        ['Arabescato White', 'Polished', '3.10', '1.70', 3, 'Rack B-02'],
        ['Glacier White', 'Honed', '3.00', '1.80', 2, 'Rack B-03'],
    ];

    /** Name, pieces, bay. */
    private const array PIECES = [
        ['Crystal White Marble', 40, 'Yard bay 1'],
        ['Nimbus Granite', 25, 'Yard bay 2'],
    ];

    /** Name, how many, low-stock level, shelf. Grout is below its level. */
    private const array SUPPLIES = [
        ['Stone adhesive, 20 kg bag', 40, 10, 'Shelf S-01'],
        ['Floor tile adhesive, 25 kg bag', 18, 5, 'Shelf S-01'],
        ['Portland cement, 40 kg bag', 30, 10, 'Shelf S-02'],
        ['Grout, warm gray, 5 kg bag', 3, 5, 'Shelf S-03'],
        ['Clear silicone, 300 ml tube', 24, 6, 'Shelf S-03'],
        ['Tile spacers, 2 mm, pack of 100', 12, 3, 'Shelf S-04'],
        ['Stone sealer, 1 liter', 8, 2, 'Shelf S-04'],
        ['Wet saw (tool, comes back)', 2, null, 'Tool room'],
    ];

    private User $mario;

    private StockService $stock;

    public function run(): void
    {
        parent::run();
        $this->mario = User::query()->where('email', 'supply@example.com')->firstOrFail();
        $this->stock = app(StockService::class);

        if (StockItem::query()->doesntExist()) {
            $this->on(21, '09:30', fn () => $this->inventory());
        }

        if ($this->isNew('Carmen Lopez')) {
            $this->held();
            $this->sourcing();
            $this->listed();
        }
    }

    private function inventory(): void
    {
        foreach (self::SLABS as [$name, $finish, $width, $length, $count, $rack]) {
            $this->stock->addSlabs($this->product(ProductType::Stone, $name), $this->mario, [
                'finish_id' => Finish::query()->where('name', $finish)->value('id'),
                'width' => $width,
                'length' => $length,
                'thickness' => '20',
                'count' => $count,
                'location' => $rack,
                'reason' => 'Shipment from the supplier.',
            ]);
        }

        foreach (self::PIECES as [$name, $count, $bay]) {
            $this->stock->addQuantity($this->product(ProductType::Stone, $name), $this->mario, [
                'unit' => QuotationUnit::Piece,
                'quantity' => (string) $count,
                'location' => $bay,
            ]);
        }

        foreach (self::SUPPLIES as [$name, $count, $level, $shelf]) {
            $supply = $this->product(ProductType::Supply, $name);
            $this->stock->setLowStock($supply, $this->mario, $level);
            $this->stock->addQuantity($supply, $this->mario, ['quantity' => (string) $count, 'location' => $shelf]);
        }
    }

    /** Paid with its stone held, its job order out, and nothing released yet. */
    private function held(): void
    {
        $carmen = $this->order('Carmen Lopez', '09175550801', ['Kitchen island', 'Backsplash'], [
            [0, 'Taj Mahal (Polished)', 2, 'sqm', 11.5, 18500],
            [1, 'Calacatta', 1, 'sqm', 5.1, 16800],
        ], 5);
        $this->on(2, '11:10', fn () => app(JobOrderService::class)->save($carmen, $this->dennis, [], $this->paper('Job order for Carmen Lopez', '0'), true));
    }

    /** A stone that is not in stock, ordered and on its way. */
    private function sourcing(): void
    {
        $dante = $this->order('Dante Flores', '09175550802', ['Feature wall'], [
            [0, 'Prisma II', 2, 'sqm', 9.6, 24500, 14],
        ], 6);
        $this->on(3, '14:20', fn () => app(JobOrderService::class)->save($dante, $this->dennis, [], $this->paper('Job order for Dante Flores', '0'), true));
    }

    /** Mia Reyes' installers finish their list, so only supplies go out. */
    private function listed(): void
    {
        $mia = Inquiry::query()->whereHas('client', fn ($client) => $client->where('full_name', 'Mia Reyes'))
            ->where('status', InquiryStatus::AssigningInstallers)->first();

        if ($mia === null) {
            return;
        }

        $installers = app(InstallerService::class);
        $joy = User::query()->where('email', 'installation@example.com')->firstOrFail();
        $projects = InstallerService::projects($mia->load(InstallerService::LOAD));

        $this->on(0, null, function () use ($installers, $joy, $mia, $projects): void {
            foreach ($projects->skip(1) as $project) {
                $installers->assign($mia, $project, Installer::query()->where('name', 'Edwin Salazar')->firstOrFail(), $joy);
            }

            $installers->submit($mia->refresh(), $joy, array_values($projects->map(fn (InquiryProject $project): int => $project->id)->all()));
        });
    }

    /**
     * Paid and checked, nothing of it installed, with a stone item on the
     * inquiry for each line. A line is its project, stone, slabs, unit,
     * quantity, unit price and, for a preorder, the days until it arrives.
     *
     * @param  list<string>  $projects
     * @param  list<array{0: int, 1: string, 2: int, 3: string, 4: float, 5: int, 6?: int}>  $lines
     */
    private function order(string $name, string $phone, array $projects, array $lines, int $daysAgo): Inquiry
    {
        $inquiry = $this->qualified($name, $phone, $projects, $daysAgo + 8);
        $only = Service::query()->where('slug', 'slab-supply-only')->value('id');
        $all = $inquiry->projects->values();

        foreach ($all as $project) {
            $project->update(['service_id' => $only]);
        }

        foreach ($lines as [$index, $stone, $slabs]) {
            $all[$index]->items()->create([
                'product_id' => $this->product(ProductType::Stone, $stone)->id,
                'width' => 300, 'length' => 180, 'size_unit' => 'cm', 'thickness' => 20, 'thickness_unit' => 'mm',
                'quantity' => $slabs,
            ]);
        }

        $this->accepted($inquiry->refresh(), $daysAgo + 6, array_map(
            fn (array $line): array => [$line[0], $line[1], '20 mm', $line[3], $line[4], $line[5], ...(isset($line[6]) ? [$line[6]] : [])],
            $lines,
        ), ['delivery' => 6500]);
        $this->pay($inquiry, $daysAgo + 2, PaymentMethod::BankTransfer);
        $this->on($daysAgo, '10:15', fn () => app(OrderVerificationService::class)->approve($inquiry->refresh(), $this->tess, null));

        return $inquiry->refresh();
    }

    private function product(ProductType $type, string $name): Product
    {
        return Product::query()->where('type', $type)->where('name', $name)->firstOrFail();
    }
}
