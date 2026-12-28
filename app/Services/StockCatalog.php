<?php

namespace App\Services;

use App\Enums\ProductType;
use App\Enums\StockMovementType;
use App\Exceptions\ActionBlocked;
use App\Models\Brand;
use App\Models\FurnitureType;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\StockItem;
use App\Models\StoneType;
use App\Models\User;
use App\Support\StockLevels;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * New stones and returned furniture that Supply Operations adds to the
 * catalog. They stay off the website and the inquiry form, and can be
 * corrected here, until they are checked.
 */
class StockCatalog
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly StockService $stock,
        private readonly StockPhotos $photos,
    ) {}

    /**
     * A stone the catalog does not have yet, with its first piece.
     *
     * @param  array{name: string, stone_type_id: int, brand_id: int, origin: string}  $stone
     * @param  array{label: string|null, finish_id: int|null, width: string, length: string, thickness: string, photos: array<array-key, UploadedFile>, main: string|null, reason: string|null}  $piece
     */
    public function addStone(User $by, array $stone, array $piece): StockItem
    {
        return DB::transaction(function () use ($by, $stone, $piece): StockItem {
            // Waits for anyone adding the same name, so the check below sees theirs.
            $slug = Product::freeSlug($stone['name']);
            $this->checkName($stone['name']);
            $product = Product::query()->create([
                'type' => ProductType::Stone, 'name' => $stone['name'], 'slug' => $slug, 'brand_id' => $stone['brand_id'],
                'is_active' => false, 'needs_check' => true,
            ]);
            $product->stone()->create(Arr::only($stone, ['stone_type_id', 'origin']));
            $this->audit->record($by, 'stone.created', $product, ['name' => [null, $stone['name']]]);
            $item = $this->stock->addPiece($product, $by, $piece);
            $this->photos->publish($product, $item, onlyMain: true);

            return $item;
        });
    }

    /** @param  array{name: string, stone_type_id: int, brand_id: int, origin: string}  $data */
    public function updateStone(Product $product, User $by, array $data): void
    {
        DB::transaction(function () use ($product, $by, $data): void {
            $product = $this->lock($product->id, ProductType::Stone);
            $this->checkName($data['name'], $product);
            $stone = $product->stone()->with('stoneType')->firstOrFail();
            $old = [$product->name, $stone->stoneType->name, $product->brand?->name, $stone->origin];
            $type = StoneType::query()->findOrFail($data['stone_type_id']);
            $misfit = $type->id === $stone->stone_type_id ? null : StockItem::query()->with('finish')->where('product_id', $product->id)
                ->whereNotNull('finish_id')->whereNotIn('finish_id', $type->finishes()->select('finishes.id'))->orderBy('id')->first();

            if ($misfit !== null) {
                throw ValidationException::withMessages(['stone_type_id' => "{$misfit->label} is {$misfit->finish?->name}, which {$type->name} does not come in."]);
            }

            $product->update(Arr::only($data, ['name', 'brand_id']));
            $stone->update(Arr::only($data, ['stone_type_id', 'origin']));

            $this->changed($by, 'stone.updated', $product, [
                'name' => [$old[0], $product->name],
                'stone_type' => [$old[1], $type->name],
                'brand' => [$old[2], Brand::query()->whereKey($data['brand_id'])->value('name')],
                'origin' => [$old[3], $stone->origin],
            ]);
        });
    }

    /**
     * A piece of furniture that came back from an order and can be sold again.
     *
     * @param  array{name: string, furniture_type_id: int, inquiry_id: int|null, condition: string, condition_note: string|null, width: string, length: string, height: string, description: string|null, photos: array<array-key, UploadedFile>, main: string|null}  $data  The size is in metres.
     */
    public function addFurniture(User $by, array $data): StockItem
    {
        return DB::transaction(function () use ($by, $data): StockItem {
            $product = Product::query()->create([
                'type' => ProductType::Furniture, 'name' => $data['name'], 'slug' => Product::freeSlug($data['name']), 'description' => $data['description'],
                'is_active' => false, 'needs_check' => true,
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

            return $item;
        });
    }

    /** @param  array{name: string, furniture_type_id: int, inquiry_id: int|null, condition: string, condition_note: string|null, width: string, length: string, height: string, description: string|null, photos: array<array-key, UploadedFile>, keep: list<int>, main: string|null}  $data */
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

            $this->changed($by, 'furniture.updated', $product, [
                ...array_combine(array_map(fn (string $key): string => $key === 'type' ? 'furniture_type' : $key, array_keys($old)), array_map(null, array_values($old), array_values($new))),
                'photos' => [null, $hasNewPhotos ? 'Changed' : null],
            ]);

            return $item;
        });
    }

    /** Takes a returned piece out of the inventory. Its history stays. */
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
            $this->audit->record($by, 'furniture.archived', $product);

            return $item;
        });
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

    /** @param  array<string, array{0: mixed, 1: mixed}>  $values */
    private function changed(User $by, string $event, Product $product, array $values): void
    {
        $values = array_filter($values, fn (array $pair): bool => $pair[0] !== $pair[1]);

        if ($values === []) {
            throw new ActionBlocked('Nothing changed.');
        }

        $this->audit->record($by, $event, $product, $values);
    }

    private function checkName(string $name, ?Product $except = null): void
    {
        if (Product::query()->where('type', ProductType::Stone)->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except?->id))->exists()) {
            throw ValidationException::withMessages(['name' => "{$name} is already in the list."]);
        }
    }

    /** @return array{StockItem, Product} */
    private function lockFurniture(StockItem $item): array
    {
        $product = $this->lock($item->product_id, ProductType::Furniture);
        $item = StockItem::query()->lockForUpdate()->findOrFail($item->id)->setRelation('product', $product);

        if ($item->archived_at !== null) {
            throw new ActionBlocked("{$product->name} is archived.");
        }

        return [$item, $product];
    }

    private function lock(int $id, ProductType $type): Product
    {
        $product = Product::query()->lockForUpdate()->findOrFail($id);
        abort_unless($product->type === $type, 404);

        if (! $product->needs_check) {
            throw new ActionBlocked("{$product->name} is already checked, so only the Administrator can change it.");
        }

        return $product;
    }
}
