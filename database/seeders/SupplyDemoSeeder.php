<?php

namespace Database\Seeders;

use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Enums\ProductType;
use App\Models\Brand;
use App\Models\Finish;
use App\Models\FurnitureType;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Service;
use App\Models\StockItem;
use App\Models\StoneType;
use App\Models\User;
use App\Services\InstallerService;
use App\Services\JobOrderService;
use App\Services\OrderVerificationService;
use App\Services\StockCatalog;
use App\Services\StockService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Supply Operations' demo data, on top of the Installation demo: stones,
 * returned furniture and supplies in the inventory, one supply running low, a
 * new stone and a returned piece that wait for a check, an
 * order with its stone held and waiting to be released, an order with only
 * supplies to release, and an order waiting at Sourcing for a preorder.
 * Never run in production.
 */
class SupplyDemoSeeder extends InstallationDemoSeeder
{
    /** Name, finish or null when not finished yet, width and length in metres, how many. Each is added on its own. */
    private const array STONES = [
        ['Taj Mahal (Polished)', 'Polished', '3.02', '1.91', 4],
        ['Calacatta', 'Polished', '3.20', '1.60', 3],
        ['Nero Marquina', 'Polished', '2.90', '1.80', 2],
        ['Arabescato White', 'Polished', '3.10', '1.70', 3],
        ['Glacier White', 'Honed', '3.00', '1.80', 2],
        ['Calacatta', null, '3.20', '1.60', 1],
        ['Crystal White Marble', 'Polished', '1.85', '1.25', 3],
        ['Nimbus Granite', 'Flamed', '1.95', '1.10', 3],
    ];

    /** Name, type, size in metres, marks or null, photos. */
    private const array RETURNED = [
        ['Duo Side Table', 'center-side-tables', ['0.60', '0.60', '0.45'], null, ['furniture/33874d758996041a2d0767401ac754f7.jpg']],
        ['Oval Table with Fluted Base', 'dining-tables', ['2.20', '1.10', '0.75'], 'A small chip under the edge.', ['furniture/oval-dining-table-2.jpg', 'furniture/oval-dining-table-3.jpg']],
    ];

    /** Name, how many, low-stock level. Grout is below its level. */
    private const array SUPPLIES = [
        ['Stone adhesive, 20 kg bag', 40, 10],
        ['Floor tile adhesive, 25 kg bag', 18, 5],
        ['Portland cement, 40 kg bag', 30, 10],
        ['Grout, warm gray, 5 kg bag', 3, 5],
        ['Clear silicone, 300 ml tube', 24, 6],
        ['Tile spacers, 2 mm, pack of 100', 12, 3],
        ['Stone sealer, 1 liter', 8, 2],
        ['Wet saw (tool, comes back)', 2, null],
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
            $this->on(1, '10:15', fn () => $this->unchecked());
        }
    }

    private function inventory(): void
    {
        foreach (self::STONES as [$name, $finish, $width, $length, $count]) {
            $product = $this->product(ProductType::Stone, $name);

            for ($i = 0; $i < $count; $i++) {
                $this->stock->addPiece($product, $this->mario, [
                    'finish_id' => $finish === null ? null : Finish::query()->where('name', $finish)->value('id'),
                    'width' => $width,
                    'length' => $length,
                    'thickness' => '20',
                    'reason' => 'Shipment from the supplier.',
                    'photos' => $this->photos($product->images->map(fn (ProductImage $image): string => $image->file->path)->all()),
                ]);
            }
        }

        foreach (self::SUPPLIES as [$name, $count, $level]) {
            $supply = $this->product(ProductType::Supply, $name);
            $this->stock->setLowStock($supply, $this->mario, $level);
            $this->stock->addQuantity($supply, $this->mario, ['quantity' => (string) $count]);
        }
    }

    /** A stone the catalog did not have, and furniture that came back. They wait for a check. */
    private function unchecked(): void
    {
        $catalog = app(StockCatalog::class);
        $catalog->addStone($this->mario, [
            'name' => 'Aurora Gold',
            'stone_type_id' => StoneType::query()->where('slug', 'quartzite')->firstOrFail()->id,
            'brand_id' => Brand::query()->where('slug', 'regray-stone')->firstOrFail()->id,
            'origin' => 'Brazil',
        ], [
            'label' => null, 'finish_id' => null, 'width' => '3.10', 'length' => '1.90', 'thickness' => '20',
            'photos' => $this->photos(['stones/20a6c46079361f7188eee57cdefe6cfb.jpg', 'stones/c3b8479269a80e4d90bbf30e55b45069.jpg']),
            'main' => null, 'reason' => 'New stone from the supplier.',
        ]);
        $from = Inquiry::query()->whereHas('statusHistory', fn ($row) => $row->where('status', InquiryStatus::PreparingMaterials))->oldest('id')->value('id');

        foreach (self::RETURNED as $i => [$name, $type, [$width, $length, $height], $marks, $photos]) {
            $catalog->addFurniture($this->mario, [
                'name' => $name,
                'furniture_type_id' => FurnitureType::query()->where('slug', $type)->firstOrFail()->id,
                // One came from before the orders were kept here.
                'inquiry_id' => $i === 0 ? $from : null,
                'condition' => $marks === null ? 'good' : 'marks',
                'condition_note' => $marks,
                'width' => $width, 'length' => $length, 'height' => $height,
                'description' => null,
                'photos' => $this->photos($photos),
                'main' => null,
            ]);
        }
    }

    /**
     * Uploads made from the catalog's own photos.
     *
     * @param  array<int, string>  $paths
     * @return list<UploadedFile>
     */
    private function photos(array $paths): array
    {
        return array_values(array_map(fn (string $path): UploadedFile => new UploadedFile(Storage::disk('public')->path($path), basename($path), test: true), $paths));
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

    /** Mia Reyes' installer finishes the list, so only supplies go out. */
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
                $installers->check($mia, $project, true, $joy);
            }

            $installers->submit($mia, $joy);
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
                'width' => 300, 'length' => 160, 'size_unit' => 'cm', 'thickness' => 20, 'thickness_unit' => 'mm',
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

    protected function product(ProductType $type, string $name): Product
    {
        return Product::query()->where('type', $type)->where('name', $name)->firstOrFail();
    }
}
