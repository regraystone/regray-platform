<?php

namespace App\Http\Controllers\Supply;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Models\Finish;
use App\Models\Product;
use App\Models\StockItem;
use App\Models\StoneType;
use App\Queries\InventoryList;
use App\Services\StockCatalog;
use App\Services\StockPhotos;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Stones in the inventory, each added and corrected on its own. */
class InventoryStoneController extends Controller
{
    private const array MESSAGES = [
        'width.*' => 'Enter the width in metres.',
        'length.*' => 'Enter the length in metres.',
        'thickness.*' => 'Enter the thickness in millimetres.',
        'finished.required' => 'Say whether it is already finished.',
        'finish_id.required_if_accepted' => 'Choose the finish it came with.',
        'product_id.*' => 'Choose the stone.',
        'name.required' => 'Enter the name of the stone.',
        'stone_type_id.required' => 'Choose the stone type.',
        'brand_id.required' => 'Choose the brand.',
        'origin.required' => 'Enter where it is from.',
    ];

    /** Adds one stone, of the list or a new one. */
    public function store(Request $request, StockService $stock, StockCatalog $catalog): RedirectResponse
    {
        $isNew = $request->boolean('new');
        $data = $request->validate([
            ...($isNew ? self::aboutStone() : ['product_id' => ['required', 'integer']]),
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
            ? $catalog->addStone($request->user(), self::stone($data), $piece)
            : $stock->addPiece($product, $request->user(), $piece);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$item->label} was added."]);

        return back(303);
    }

    /** Corrects a new stone itself, until it is checked. */
    public function update(Request $request, Product $product, StockCatalog $catalog): RedirectResponse
    {
        abort_unless($product->type === ProductType::Stone, 404);
        $data = $request->validate(self::aboutStone(), self::MESSAGES);

        $catalog->updateStone($product, $request->user(), self::stone($data));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Details of {$data['name']} saved."]);

        return back(303);
    }

    /** Corrects one stone entered with the wrong label, size, finish or photos. */
    public function details(Request $request, StockItem $stockItem, StockService $stock): RedirectResponse
    {
        abort_unless($stockItem->product->type === ProductType::Stone, 404);
        $data = $request->validate([...self::aboutPiece(), 'keep' => ['array'], 'keep.*' => ['integer']], self::MESSAGES);

        $item = $stock->updateStone($stockItem, $request->user(), [
            ...self::piece($data, (int) $stockItem->product->stone?->stone_type_id, $stockItem->finish_id),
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
            'width' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99'],
            'length' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99'],
            'thickness' => ['required', 'numeric', 'decimal:0,1', 'gt:0', 'max:999'],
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
     * @param  int|null  $now  The finish it has, which stays allowed when it is no longer offered.
     * @return array{label: string|null, width: string, length: string, thickness: string, finish_id: int|null, main: string|null}
     */
    private static function piece(array $data, int $type, ?int $now = null): array
    {
        $finish = filter_var($data['finished'], FILTER_VALIDATE_BOOLEAN) ? (int) $data['finish_id'] : null;

        if ($finish !== null && $finish !== $now && ! Finish::query()->whereKey($finish)->where('is_active', true)->where('is_advisory', false)
            ->whereIn('id', StoneType::query()->whereKey($type)->first()?->finishes()->select('finishes.id') ?? [])->exists()) {
            throw ValidationException::withMessages(['finish_id' => 'That finish is not one this stone type comes in.']);
        }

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
