<?php

namespace App\Http\Controllers\Supply;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Models\StockItem;
use App\Queries\SupplyWork;
use App\Services\PriceList;
use App\Services\StockCatalog;
use App\Services\StockPhotos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Furniture that was returned from an order and can be sold again. */
class InventoryFurnitureController extends Controller
{
    public function __construct(private readonly StockCatalog $catalog, private readonly SupplyWork $work) {}

    public function store(Request $request): RedirectResponse
    {
        $item = $this->catalog->addFurniture($request->user(), $this->validated($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$item->title()} added to the inventory."]);

        return back(303);
    }

    public function update(Request $request, StockItem $stockItem): RedirectResponse
    {
        abort_unless($stockItem->product->type === ProductType::Furniture, 404);
        $keep = $request->validate(['keep' => ['array'], 'keep.*' => ['integer']])['keep'] ?? [];

        $item = $this->catalog->updateFurniture($stockItem, $request->user(), [
            ...$this->validated($request, $stockItem),
            'keep' => array_values(array_map('intval', $keep)),
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Details of {$item->title()} saved."]);

        return back(303);
    }

    public function archive(Request $request, StockItem $stockItem): RedirectResponse
    {
        abort_unless($stockItem->product->type === ProductType::Furniture, 404);
        $item = $this->catalog->archive($stockItem, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$item->title()} archived."]);

        return back(303);
    }

    /** @return array{name: string, furniture_type_id: int, inquiry_id: int|null, condition: string, condition_note: string|null, width: string, length: string, height: string, description: string|null, photos: array<array-key, UploadedFile>, main: string|null, price?: string|null, unit?: string|null} */
    private function validated(Request $request, ?StockItem $item = null): array
    {
        $side = ['required', 'integer', 'min:1', 'max:9900'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'furniture_type_id' => ['required', 'integer', Rule::exists('furniture_types', 'id')],
            'inquiry_id' => ['nullable', 'integer'],
            'condition' => ['required', Rule::in(array_keys(StockItem::CONDITIONS))],
            'condition_note' => ['required_if:condition,marks', 'nullable', 'string', 'max:500'],
            'width' => $side, 'length' => $side, 'height' => $side,
            'description' => ['nullable', 'string', 'max:2000'],
            ...StockPhotos::rules(),
            ...PriceList::rulesFor($request->user()),
        ], [
            'name.required' => 'Enter what the piece is.',
            'furniture_type_id.required' => 'Choose the furniture type.',
            'condition.required' => 'Choose its condition.',
            'condition_note.required_if' => 'Say what the marks are.',
            'unit.required_with' => 'Choose what the price is per.',
            'width.*' => 'Enter the width in whole centimetres.',
            'length.*' => 'Enter the length in whole centimetres.',
            'height.*' => 'Enter the height in whole centimetres.',
        ]);
        $inquiry = isset($data['inquiry_id']) ? (int) $data['inquiry_id'] : null;

        if ($inquiry !== null && $inquiry !== $item?->returned_inquiry_id && $this->work->reached()->whereKey($inquiry)->doesntExist()) {
            throw ValidationException::withMessages(['inquiry_id' => 'Choose the order it came back from.']);
        }

        $metres = fn (string $field): string => number_format((int) $data[$field] / 100, 2, '.', '');

        return [
            'name' => $data['name'],
            'furniture_type_id' => (int) $data['furniture_type_id'],
            'inquiry_id' => $inquiry,
            'condition' => $data['condition'],
            'condition_note' => $data['condition_note'] ?? null,
            'width' => $metres('width'),
            'length' => $metres('length'),
            'height' => $metres('height'),
            'description' => $data['description'] ?? null,
            'photos' => $request->file('photos') ?? [],
            'main' => $data['main'] ?? null,
            ...(array_key_exists('price', $data) ? ['price' => $data['price'], 'unit' => $data['unit'] ?? null] : []),
        ];
    }
}
