<?php

namespace App\Http\Controllers\Supply;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Models\Finish;
use App\Models\StockItem;
use App\Models\StoneType;
use App\Queries\InventoryList;
use App\Services\PriceList;
use App\Services\StockCatalog;
use App\Services\StockPhotos;
use App\Services\StockService;
use App\Support\SlabSizes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Stones in the inventory, each added and corrected on its own. */
class InventoryStoneController extends Controller
{
    private const array MESSAGES = [
        'width.*' => 'Choose the size.',
        'length.*' => 'Choose the size.',
        'thickness.*' => 'Choose the thickness.',
        'finished.required' => 'Say whether it is already finished.',
        'finish_id.required_if_accepted' => 'Choose the finish it came with.',
        'product_id.*' => 'Choose the stone.',
        'name.required' => 'Enter the name of the stone.',
        'stone_type_id.required' => 'Choose the stone type.',
        'brand_id.required' => 'Choose the brand.',
        'origin.required' => 'Enter where it is from.',
        'unit.required_with' => 'Choose what the price is per.',
    ];

    /** Adds one stone, of the list or a new one. */
    public function store(Request $request, StockService $stock, StockCatalog $catalog): RedirectResponse
    {
        $isNew = $request->boolean('new');
        $data = $request->validate([
            ...($isNew ? [...self::aboutStone(), ...PriceList::rulesFor($request->user())] : ['product_id' => ['required', 'integer']]),
            ...self::aboutPiece(),
            'reason' => ['nullable', 'string', 'max:500'],
        ], self::MESSAGES);
        $product = $isNew ? null : InventoryList::stones()->with('stone')->find((int) $data['product_id']);

        if (! $isNew && $product === null) {
            throw ValidationException::withMessages(['product_id' => 'Choose the stone.']);
        }

        $piece = [
            ...self::piece($data, (int) ($product->stone->stone_type_id ?? $data['stone_type_id'] ?? 0)),
            'photos' => $request->file('photos') ?? [],
            'reason' => $data['reason'] ?? null,
        ];
        $item = $product === null
            ? $catalog->addStone($request->user(), self::stone($data), $piece, ['price' => $data['price'] ?? null, 'unit' => $data['unit'] ?? null])
            : $stock->addPiece($product, $request->user(), $piece);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$item->label} was added."]);

        return back(303);
    }

    /** Corrects one stone entered with the wrong label, size, finish or photos. */
    public function details(Request $request, StockItem $stockItem, StockService $stock): RedirectResponse
    {
        abort_unless($stockItem->product->type === ProductType::Stone, 404);
        $data = $request->validate([...self::aboutPiece(), 'keep' => ['array'], 'keep.*' => ['integer']], self::MESSAGES);

        $item = $stock->updateStone($stockItem, $request->user(), [
            ...self::piece($data, (int) $stockItem->product->stone?->stone_type_id, $stockItem),
            'photos' => $request->file('photos') ?? [],
            'keep' => array_values(array_map('intval', $data['keep'] ?? [])),
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Details of {$item->title()} saved."]);

        return back(303);
    }

    /** @return array<string, list<mixed>> */
    private static function aboutStone(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'stone_type_id' => ['required', 'integer', Rule::exists('stone_types', 'id')->where('is_active', true)->whereNull('archived_at')],
            'brand_id' => ['required', 'integer', Rule::exists('brands', 'id')->where('is_active', true)->whereNull('archived_at')],
            'origin' => ['required', 'string', 'max:255'],
        ];
    }

    /** @return array<string, list<mixed>> */
    private static function aboutPiece(): array
    {
        return [
            'label' => ['nullable', 'string', 'max:150'],
            'width' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:'.SlabSizes::MOST_METRES],
            'length' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:'.SlabSizes::MOST_METRES],
            'thickness' => ['required', 'numeric', 'decimal:0,1', 'gt:0', 'max:'.SlabSizes::MOST_MILLIMETRES],
            'finished' => ['required', 'boolean'],
            'finish_id' => ['required_if_accepted:finished', 'nullable', 'integer'],
            ...StockPhotos::rules(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, stone_type_id: int, brand_id: int, origin: string}
     */
    private static function stone(array $data): array
    {
        return ['name' => $data['name'], 'stone_type_id' => (int) $data['stone_type_id'], 'brand_id' => (int) $data['brand_id'], 'origin' => $data['origin']];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  StockItem|null  $now  The stone as it is. Its finish and size stay allowed when they are no longer offered.
     * @return array{label: string|null, width: string, length: string, thickness: string, finish_id: int|null, main: string|null}
     */
    private static function piece(array $data, int $type, ?StockItem $now = null): array
    {
        $finish = filter_var($data['finished'], FILTER_VALIDATE_BOOLEAN) ? (int) $data['finish_id'] : null;

        if ($finish !== null && $finish !== $now?->finish_id && ! Finish::query()->whereKey($finish)->where('is_active', true)->where('is_advisory', false)
            ->whereIn('id', StoneType::query()->whereKey($type)->first()?->finishes()->select('finishes.id') ?? [])->exists()) {
            throw ValidationException::withMessages(['finish_id' => 'That finish is not one this stone type comes in.']);
        }

        SlabSizes::check(['width' => $data['width'], 'length' => $data['length'], 'thickness' => $data['thickness']], $now?->only(['width', 'length', 'thickness']));

        return [
            'label' => $data['label'] ?? null,
            'width' => (string) $data['width'],
            'length' => (string) $data['length'],
            'thickness' => (string) $data['thickness'],
            'finish_id' => $finish,
            'main' => $data['main'] ?? null,
        ];
    }
}
