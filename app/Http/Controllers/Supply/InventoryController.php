<?php

namespace App\Http\Controllers\Supply;

use App\Enums\ProductType;
use App\Enums\QuotationUnit;
use App\Enums\StockState;
use App\Http\Controllers\Controller;
use App\Http\Presenters\SupplyPresenter;
use App\Models\Finish;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockItem;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\StoneType;
use App\Queries\SupplyWork;
use App\Services\MaterialReleaseService;
use App\Services\StockService;
use App\Support\Paging;
use App\Support\StockLevels;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The inventory: natural stone per slab, other stone and supplies by quantity,
 * and every movement. Furniture is never in it.
 */
class InventoryController extends Controller
{
    private const array TABS = ['slabs' => 'Slabs', 'other' => 'Other stones', 'supplies' => 'Supplies', 'movements' => 'Movements'];

    public function index(Request $request, SupplyWork $work): Response
    {
        $tab = $request->string('tab')->toString();
        $tab = isset(self::TABS[$tab]) ? $tab : 'slabs';
        $filters = [
            'tab' => $tab,
            'search' => trim($request->string('search')->toString()),
            'type' => $request->string('type')->toString(),
            'state' => StockState::tryFrom($request->string('state')->toString())->value ?? '',
            'location' => $request->string('location')->toString(),
        ];

        if ($tab === 'movements') {
            $movements = Paging::of(StockMovement::query()
                ->with(['stockItem.product', 'user', 'inquiryItem.project.inquiry', 'projectSupply.project.inquiry'])
                ->when($filters['search'] !== '', fn (Builder $query) => $query->whereHas('stockItem', fn (Builder $stock) => $this->search($stock, $filters['search'])))
                ->latest('moved_at')->latest('id'));
            $rows = $movements->getCollection()->map(fn (StockMovement $movement): array => SupplyPresenter::movement($movement));
        } else {
            $movements = Paging::of($this->rows($tab, $filters));
            $history = StockMovement::query()->with(['user', 'stockItem.product', 'inquiryItem.project.inquiry', 'projectSupply.project.inquiry'])
                ->whereIn('stock_item_id', $movements->getCollection()->pluck('id'))->latest('moved_at')->latest('id')->get()->groupBy('stock_item_id');
            $rows = $movements->getCollection()->map(fn (StockItem $item): array => SupplyPresenter::stock($item, $history->get($item->id, collect())));
        }

        return Inertia::render('supply/inventory', [
            'filters' => $filters,
            'tabs' => array_map(fn (string $value, string $label): array => [
                'value' => $value,
                'label' => $label,
                'count' => $value === 'movements' ? null : $this->kind($value)->count(),
            ], array_keys(self::TABS), self::TABS),
            'stats' => $this->stats($work),
            'paging' => Paging::present($movements),
            'rows' => $rows,
            'types' => StoneType::query()->orderBy('sort_order')->get(['id', 'name'])->map(fn (StoneType $type): array => ['value' => (string) $type->id, 'label' => $type->name])->all(),
            'states' => array_map(fn (StockState $state): array => ['value' => $state->value, 'label' => $state->label()], StockState::cases()),
            'locations' => MaterialReleaseService::locations(),
            'choices' => $this->choices(),
        ]);
    }

    /** Adds slabs, other stone or supplies to the inventory. */
    public function store(Request $request, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['slab', 'other', 'supply'])],
            'product_id' => [Rule::requiredIf(fn (): bool => $request->input('kind') !== 'supply' || blank($request->input('name'))), 'nullable', 'integer', Rule::exists('products', 'id')],
            'name' => ['nullable', 'string', 'max:150'],
            'low_stock_level' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'variant_id' => ['nullable', 'integer', Rule::exists('product_variants', 'id')->where('product_id', $request->integer('product_id'))],
            'finish_id' => ['nullable', 'integer', Rule::exists('finishes', 'id')],
            'width' => ['required_if:kind,slab', 'nullable', 'numeric', 'gt:0', 'max:99'],
            'length' => ['required_if:kind,slab', 'nullable', 'numeric', 'gt:0', 'max:99'],
            'thickness' => ['required_if:kind,slab', 'nullable', 'numeric', 'gt:0', 'max:999'],
            'count' => ['required_if:kind,slab', 'nullable', 'integer', 'min:1', 'max:50'],
            'unit' => ['required_if:kind,other', 'nullable', Rule::enum(QuotationUnit::class)],
            'quantity' => ['required_unless:kind,slab', 'nullable', 'numeric', 'gt:0', 'max:999999'],
            'location' => ['nullable', 'string', 'max:60'],
            'reason' => ['nullable', 'string', 'max:500'],
            'photo' => ['nullable', 'image', 'max:10240'],
        ], [
            'product_id.required' => 'Choose what came in.',
            'width.required_if' => 'Enter the slab size.',
            'length.required_if' => 'Enter the slab size.',
            'thickness.required_if' => 'Enter the thickness.',
            'count.required_if' => 'Say how many slabs.',
            'quantity.required_unless' => 'Enter how much came in.',
        ]);

        $by = $request->user();
        $product = $data['kind'] === 'supply' && blank($data['product_id'] ?? null)
            ? $stock->newSupply($by, trim((string) $data['name']), isset($data['low_stock_level']) ? (int) $data['low_stock_level'] : null)
            : Product::query()->with('stone')->findOrFail($request->integer('product_id'));

        $expected = match ($data['kind']) {
            'slab' => $product->type === ProductType::Stone && StockItem::isSlabProduct($product),
            'other' => $product->type === ProductType::Stone && ! StockItem::isSlabProduct($product),
            default => $product->type === ProductType::Supply,
        };
        abort_unless($expected, 422, 'That product is not kept that way.');

        if ($data['kind'] === 'slab') {
            $slabs = $stock->addSlabs($product, $by, [
                'variant' => $request->filled('variant_id') ? ProductVariant::query()->find($request->integer('variant_id')) : null,
                'finish_id' => $request->filled('finish_id') ? $request->integer('finish_id') : null,
                'width' => (string) $data['width'],
                'length' => (string) $data['length'],
                'thickness' => (string) $data['thickness'],
                'count' => (int) $data['count'],
                'location' => $request->string('location')->toString(),
                'reason' => $request->string('reason')->toString(),
                'photo' => $request->file('photo'),
            ]);
            $message = "{$slabs->count()} ".str('slab')->plural($slabs->count())." of {$product->name} added: ".$slabs->pluck('code')->implode(', ').'.';
        } else {
            $item = $stock->addQuantity($product, $by, [
                'finish_id' => $request->filled('finish_id') ? $request->integer('finish_id') : null,
                'unit' => QuotationUnit::tryFrom($request->string('unit')->toString()),
                'quantity' => (string) $data['quantity'],
                'location' => $request->string('location')->toString(),
                'reason' => $request->string('reason')->toString(),
            ]);
            $message = $stock->amount($item, (float) $data['quantity'])." of {$product->name} added.";
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back(303);
    }

    /** Puts right what is available after a count. */
    public function count(Request $request, StockItem $stockItem, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'counted' => ['required', 'numeric', 'min:0', 'max:999999'],
            'reason' => ['required', 'string', 'max:500'],
        ], ['counted.required' => 'Enter what you counted.', 'reason.required' => 'Say why it is different.']);

        $stock->count($stockItem, $request->user(), (float) $data['counted'], trim($data['reason']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Count saved.']);

        return back(303);
    }

    public function move(Request $request, StockItem $stockItem, StockService $stock): RedirectResponse
    {
        $data = $request->validate(['location' => ['required', 'string', 'max:60']], ['location.required' => 'Enter where it is now.']);

        $stock->move($stockItem, $request->user(), $data['location']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Moved to '.trim($data['location']).'.']);

        return back(303);
    }

    public function damaged(Request $request, StockItem $stockItem, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'reason' => ['required', 'string', 'max:500'],
        ], ['reason.required' => 'Say what happened.']);

        $stock->damage($stockItem, $request->user(), (float) ($data['quantity'] ?? 1), trim($data['reason']));
        Inertia::flash('toast', ['type' => 'success', 'message' => ($stockItem->code ?? $stockItem->product->name).' marked damaged.']);

        return back(303);
    }

    /** A supply's low-stock level. */
    public function supply(Request $request, Product $product, StockService $stock): RedirectResponse
    {
        abort_unless($product->type === ProductType::Supply, 404);
        $data = $request->validate(['low_stock_level' => ['nullable', 'integer', 'min:0', 'max:99999']]);

        $stock->setLowStock($product, $request->user(), isset($data['low_stock_level']) ? (int) $data['low_stock_level'] : null);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Low-stock level of {$product->name} saved."]);

        return back(303);
    }

    /**
     * @param  array{tab: string, search: string, type: string, state: string, location: string}  $filters
     * @return Builder<StockItem>
     */
    private function rows(string $tab, array $filters): Builder
    {
        return $this->kind($tab)
            ->with(['product.stone.stoneType', 'variant', 'finish', 'location', 'photo'])
            ->when($filters['search'] !== '', fn (Builder $query) => $this->search($query, $filters['search']))
            ->when($filters['type'] !== '', fn (Builder $query) => $query->whereHas('product.stone', fn (Builder $stone) => $stone->where('stone_type_id', (int) $filters['type'])))
            ->when($filters['location'] !== '', fn (Builder $query) => $query->whereHas('location', fn (Builder $location) => $location->where('name', $filters['location'])))
            ->when($filters['state'] !== '', fn (Builder $query) => $query->where(DB::raw(match ($filters['state']) {
                'reserved' => 'coalesce(levels.reserved, 0)',
                'released' => 'coalesce(levels.released, 0)',
                'damaged' => 'coalesce(levels.damaged, 0)',
                default => 'coalesce(levels.available, 0)',
            }), '>', 0))
            ->orderBy(Product::select('name')->whereColumn('products.id', 'stock_items.product_id'))
            ->orderBy('stock_items.code')
            ->orderBy('stock_items.id');
    }

    /** @return Builder<StockItem> */
    private function kind(string $tab): Builder
    {
        $query = StockLevels::items();

        return match ($tab) {
            'supplies' => $query->whereHas('product', fn (Builder $product) => $product->where('type', ProductType::Supply)),
            'other' => $query->whereNotNull('stock_items.unit'),
            default => $query->whereNull('stock_items.unit')->whereHas('product', fn (Builder $product) => $product->where('type', ProductType::Stone)),
        };
    }

    /**
     * @param  Builder<StockItem>  $query
     * @return Builder<StockItem>
     */
    private function search(Builder $query, string $search): Builder
    {
        $like = '%'.mb_strtolower($search).'%';

        return $query->where(fn (Builder $inner) => $inner
            ->whereRaw('lower(coalesce(stock_items.code, \'\')) like ?', [$like])
            ->orWhereHas('product', fn (Builder $product) => $product->whereRaw('lower(name) like ?', [$like])));
    }

    /** @return array<string, mixed> */
    private function stats(SupplyWork $work): array
    {
        $slabs = $this->kind('slabs')->get();
        $available = $slabs->filter(fn (StockItem $item): bool => (float) $item->getAttribute('available') > 0);
        $reserved = $slabs->filter(fn (StockItem $item): bool => (float) $item->getAttribute('reserved') > 0);
        $low = ProductVariant::query()->whereNotNull('low_stock_level')
            ->whereIn('id', StockItem::query()->whereNotNull('product_variant_id')->select('product_variant_id'))
            ->get()->filter(fn (ProductVariant $variant): bool => StockLevels::ofVariant($variant->id) <= (int) $variant->low_stock_level)->count();
        $preorders = $work->waitingPreorders()->get();

        return [
            'available' => $available->count(),
            'stones' => $available->pluck('product_id')->unique()->count(),
            'reserved' => $reserved->count(),
            'orders' => DB::table('stock_movements')->whereIn('stock_item_id', $reserved->pluck('id'))->whereNotNull('inquiry_item_id')
                ->join('inquiry_items', 'inquiry_items.id', '=', 'stock_movements.inquiry_item_id')
                ->join('inquiry_projects', 'inquiry_projects.id', '=', 'inquiry_items.inquiry_project_id')
                ->distinct()->count('inquiry_projects.inquiry_id'),
            'low' => $low,
            'preorders' => $preorders->count(),
            'late' => $preorders->filter->isLate()->count(),
        ];
    }

    /**
     * What the Add stock form offers.
     *
     * @return array<string, mixed>
     */
    private function choices(): array
    {
        $stones = Product::query()->with(['stone', 'variants.size', 'variants.thickness'])
            ->where('type', ProductType::Stone)->where('is_active', true)->orderBy('name')->get();
        $metres = ['cm' => 0.01, 'mm' => 0.001, 'm' => 1, 'in' => 0.0254, 'ft' => 0.3048];

        return [
            'slab' => $stones->filter(fn (Product $product): bool => StockItem::isSlabProduct($product))->map(fn (Product $product): array => [
                'value' => (string) $product->id,
                'label' => $product->name,
                'variants' => $product->variants->filter(fn (ProductVariant $variant): bool => $variant->size !== null)->map(fn (ProductVariant $variant): array => [
                    'value' => (string) $variant->id,
                    'label' => implode(', ', array_filter([$variant->size?->label(), $variant->thickness?->label()])),
                    'width' => StockItem::number((float) $variant->size?->width * ($metres[$variant->size->unit ?? 'cm'] ?? 0.01)),
                    'length' => StockItem::number((float) $variant->size?->length * ($metres[$variant->size->unit ?? 'cm'] ?? 0.01)),
                    'thickness' => $variant->thickness === null ? '' : StockItem::number((float) $variant->thickness->value * ($variant->thickness->unit === 'cm' ? 10 : 1)),
                ])->values()->all(),
            ])->values()->all(),
            'other' => $stones->reject(fn (Product $product): bool => StockItem::isSlabProduct($product))
                ->map(fn (Product $product): array => ['value' => (string) $product->id, 'label' => $product->name])->values()->all(),
            'supply' => Product::query()->where('type', ProductType::Supply)->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Product $product): array => ['value' => (string) $product->id, 'label' => $product->name])->all(),
            'finishes' => Finish::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'name'])
                ->map(fn (Finish $finish): array => ['value' => (string) $finish->id, 'label' => $finish->name])->all(),
            'units' => array_map(fn (QuotationUnit $unit): array => ['value' => $unit->value, 'label' => $unit->value], QuotationUnit::cases()),
            'locations' => StockLocation::query()->orderBy('name')->pluck('name')->all(),
        ];
    }
}
