<?php

namespace App\Services;

use App\Enums\ProductType;
use App\Enums\StockMovementType;
use App\Exceptions\ActionBlocked;
use App\Models\FurnitureType;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\StockItem;
use App\Models\User;
use App\Support\SlabSizes;
use App\Support\StockLevels;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * New stones and returned furniture that Supply Operations adds to the
 * catalog. They are on the website right away. A stone's own details are then
 * the Administrator's to change; a returned piece stays Supply's.
 */
class StockCatalog
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly StockService $stock,
        private readonly StockPhotos $photos,
        private readonly PriceList $prices,
    ) {}

    /**
     * A stone the catalog does not have yet, with its first piece.
     *
     * @param  array{name: string, stone_type_id: int, brand_id: int, origin: string}  $stone
     * @param  array{label: string|null, finish_id: int|null, width: string, length: string, thickness: string, photos: array<array-key, UploadedFile>, main: string|null, reason: string|null}  $piece
     * @param  array{price: string|null, unit: string|null}|null  $price  Of its size, when an Administrator adds it.
     */
    public function addStone(User $by, array $stone, array $piece, ?array $price = null): StockItem
    {
        return DB::transaction(function () use ($by, $stone, $piece, $price): StockItem {
            // Waits for anyone adding the same name, so the check below sees theirs.
            $slug = Product::freeSlug($stone['name']);

            $same = Product::query()->where('type', ProductType::Stone)->whereRaw('lower(name) = ?', [mb_strtolower($stone['name'])])->orderByRaw('archived_at is not null')->first();

            if ($same !== null) {
                throw ValidationException::withMessages(['name' => $same->archived_at === null
                    ? "{$same->name} is already in the list."
                    : "{$same->name} is archived. The Administrator can restore it, then you can add to it."]);
            }

            $product = Product::query()->create([
                'type' => ProductType::Stone, 'name' => $stone['name'], 'slug' => $slug, 'brand_id' => $stone['brand_id'],
                'is_active' => true,
            ]);
            $product->stone()->create(Arr::only($stone, ['stone_type_id', 'origin']));
            $this->audit->record($by, 'stone.created', $product, ['name' => [null, $stone['name']]]);
            $item = $this->stock->addPiece($product, $by, $piece);
            $this->photos->publish($product, $item, onlyMain: true);

            if (filled($price['price'] ?? null)) {
                $this->prices->set($by, $product->variants()->create([...SlabSizes::rows($piece), 'position' => 0]), $price['price'], $price['unit']);
            }

            return $item;
        });
    }

    /**
     * A piece of furniture that came back from an order and can be sold again.
     *
     * @param  array{name: string, furniture_type_id: int, inquiry_id: int|null, condition: string, condition_note: string|null, width: string, length: string, height: string, description: string|null, photos: array<array-key, UploadedFile>, main: string|null, price?: string|null, unit?: string|null}  $data  The size is in metres.
     */
    public function addFurniture(User $by, array $data): StockItem
    {
        return DB::transaction(function () use ($by, $data): StockItem {
            $product = Product::query()->create([
                'type' => ProductType::Furniture, 'name' => $data['name'], 'slug' => Product::freeSlug($data['name']), 'description' => $data['description'],
                'is_active' => true,
            ]);
            $product->furniture()->create(['furniture_type_id' => $data['furniture_type_id'], 'is_finished' => true]);
            $from = Inquiry::query()->with('client')->find($data['inquiry_id']);
            $item = $this->stock->addPiece($product, $by, [
                ...$this->piece($data),
                'photos' => $data['photos'],
                'main' => $data['main'],
                'reason' => ($from === null ? '' : "From {$from->reference}, {$from->client->full_name}. ").StockItem::CONDITIONS[$data['condition']].'.',
            ]);
            $this->photos->publish($product, $item, onlyMain: false);
            $this->price($by, $product, $data);

            return $item;
        });
    }

    /** @param  array{name: string, furniture_type_id: int, inquiry_id: int|null, condition: string, condition_note: string|null, width: string, length: string, height: string, description: string|null, photos: array<array-key, UploadedFile>, keep: list<int>, main: string|null, price?: string|null, unit?: string|null}  $data  Without a price, it keeps the one it has. */
    public function updateFurniture(StockItem $item, User $by, array $data): StockItem
    {
        return DB::transaction(function () use ($item, $by, $data): StockItem {
            [$item, $product] = $this->lockFurniture($item);
            $furniture = $product->furniture()->with('furnitureType')->firstOrFail();
            $about = fn (): array => [
                'name' => $product->name,
                'type' => FurnitureType::query()->whereKey($furniture->furniture_type_id)->value('name'),
                'size' => $item->size(),
                'condition' => StockItem::CONDITIONS[$item->condition] ?? null,
                'condition_note' => $item->condition_note,
                'returned_from' => Inquiry::query()->whereKey($item->returned_inquiry_id)->value('reference'),
                'description' => $product->description,
            ];
            $old = $about();

            $product->update(Arr::only($data, ['name', 'description']));
            $furniture->update(Arr::only($data, ['furniture_type_id']));
            $item->update($this->piece($data));
            $new = $about();
            $hasNewPhotos = $this->photos->save($item, $data['photos'], $data['keep'], $data['main'], $by);

            if ($hasNewPhotos) {
                $this->photos->publish($product, $item, onlyMain: false);
            }

            $hasNewPrice = $this->price($by, $product, $data);
            $this->changed($by, 'furniture.updated', $product, [
                ...array_combine(array_map(fn (string $key): string => $key === 'type' ? 'furniture_type' : $key, array_keys($old)), array_map(null, array_values($old), array_values($new))),
                'photos' => [null, $hasNewPhotos ? 'Changed' : null],
            ], $hasNewPrice);

            return $item;
        });
    }

    /** Takes a returned piece out of the inventory and off the website. Its history stays. */
    public function archive(StockItem $item, User $by): StockItem
    {
        return DB::transaction(function () use ($item, $by): StockItem {
            [$item, $product] = $this->lockFurniture($item);
            $levels = StockLevels::items()->findOrFail($item->id);

            if ((float) $levels->getAttribute('reserved') > 0 || (float) $levels->getAttribute('released') > 0) {
                throw new ActionBlocked("{$item->title()} is on an order, so it cannot be archived.");
            }

            if ((float) $levels->getAttribute('available') > 0) {
                $this->stock->record($item, StockMovementType::Adjusted, -1, $by, 'Archived.');
            }

            $item->update(['archived_at' => now()]);
            $product->update(['is_active' => false]);
            $this->audit->record($by, 'furniture.archived', $product);

            return $item;
        });
    }

    /**
     * The price of a returned piece, on its only row. Supply Operations sends none, so it stays.
     *
     * @param  array{price?: string|null, unit?: string|null, ...}  $data
     */
    private function price(User $by, Product $product, array $data): bool
    {
        if (! array_key_exists('price', $data) || (blank($data['price']) && $product->variants()->doesntExist())) {
            return false;
        }

        return $this->prices->set($by, $product->variants()->firstOrCreate([], ['position' => 0]), $data['price'], $data['unit'] ?? null);
    }

    /**
     * What describes a returned piece itself.
     *
     * @param  array{name: string, inquiry_id: int|null, condition: string, condition_note: string|null, width: string, length: string, height: string, ...}  $data
     * @return array{label: string, width: string, length: string, height: string, condition: string, condition_note: string|null, returned_inquiry_id: int|null}
     */
    private function piece(array $data): array
    {
        return [
            'label' => $data['name'],
            'width' => $data['width'],
            'length' => $data['length'],
            'height' => $data['height'],
            'condition' => $data['condition'],
            'condition_note' => $data['condition'] === 'marks' ? $data['condition_note'] : null,
            'returned_inquiry_id' => $data['inquiry_id'],
        ];
    }

    /**
     * @param  array<string, array{0: mixed, 1: mixed}>  $values
     * @param  bool  $hasMore  Something else changed, which has its own record.
     */
    private function changed(User $by, string $event, Product $product, array $values, bool $hasMore): void
    {
        $values = array_filter($values, fn (array $pair): bool => $pair[0] !== $pair[1]);

        if ($values === [] && ! $hasMore) {
            throw new ActionBlocked('Nothing changed.');
        }

        if ($values !== []) {
            $this->audit->record($by, $event, $product, $values);
        }
    }

    /** @return array{StockItem, Product} */
    private function lockFurniture(StockItem $item): array
    {
        $product = Product::query()->lockForUpdate()->findOrFail($item->product_id);
        abort_unless($product->type === ProductType::Furniture, 404);
        $item = StockItem::query()->lockForUpdate()->findOrFail($item->id)->setRelation('product', $product);

        if ($item->archived_at !== null || $product->archived_at !== null) {
            throw new ActionBlocked("{$product->name} is archived.");
        }

        return [$item, $product];
    }
}
