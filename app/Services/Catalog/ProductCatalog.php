<?php

namespace App\Services\Catalog;

use App\Enums\ChoiceKind;
use App\Enums\ProductType;
use App\Exceptions\ActionBlocked;
use App\Models\DetailField;
use App\Models\DetailFieldOption;
use App\Models\FurnitureType;
use App\Models\InquiryItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductPrice;
use App\Models\ProductVariant;
use App\Models\ProjectSupply;
use App\Models\StockItem;
use App\Models\StoneType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The saves of the stones and furniture on the website. Returned furniture
 * and supplies are added by Supply Operations on the Inventory page; a stone
 * they add stays off the website until it is checked here.
 */
class ProductCatalog
{
    public function __construct(
        private readonly CatalogAudit $audit,
        private readonly CatalogFiles $files,
    ) {}

    /**
     * The table shapes a piece of furniture can have: the shape question's
     * choices, without a custom or "advise me" one, by option id.
     *
     * @return Collection<int, string>
     */
    public static function shapes(): Collection
    {
        return self::options(fn (Builder $question) => $question->where('slug', DetailField::TABLE_SHAPE), false);
    }

    /**
     * The table base designs, from each base design question, by option id.
     *
     * @return Collection<int, string>
     */
    public static function baseDesigns(): Collection
    {
        return self::options(fn (Builder $question) => $question->where('slug', 'like', 'table_base_design%'), true);
    }

    /**
     * @param  array<string, mixed>  $data  The drawer's checked values.
     * @param  list<UploadedFile>  $gallery
     */
    public function create(User $by, ProductType $kind, array $data, UploadedFile $thumbnail, array $gallery): Product
    {
        return DB::transaction(function () use ($by, $kind, $data, $thumbnail, $gallery): Product {
            $product = Product::query()->create([
                'type' => $kind,
                'slug' => Product::freeSlug((string) $data['name']),
                'name' => $data['name'],
                'brand_id' => $data['brand_id'] ?? null,
                'description' => $data['description'] ?? null,
                'is_active' => (bool) $data['is_active'],
            ]);
            $this->details($product, $data);
            $this->images($product, $by, $data, $thumbnail, $gallery);
            $this->audit->created($by, $product, self::snapshot($product));

            return $product;
        });
    }

    /**
     * @param  array<string, mixed>  $data  The drawer's checked values.
     * @param  list<UploadedFile>  $gallery
     */
    public function update(Product $product, User $by, array $data, ?UploadedFile $thumbnail, array $gallery): void
    {
        DB::transaction(function () use ($product, $by, $data, $thumbnail, $gallery): void {
            $product = self::lock($product);
            $before = self::snapshot($product);
            $product->update([
                'name' => $data['name'],
                'brand_id' => $data['brand_id'] ?? null,
                'description' => $data['description'] ?? null,
                // One waiting to be checked stays off the website until it is.
                'is_active' => ! $product->needs_check && (bool) $data['is_active'],
            ]);
            $this->details($product, $data);
            $this->images($product, $by, $data, $thumbnail, $gallery);
            $this->audit->updated($by, $product, $before, self::snapshot($product));
        });
    }

    public function switch(Product $product, User $by, bool $on): void
    {
        DB::transaction(function () use ($product, $by, $on): void {
            $product = self::lock($product);

            if ($product->needs_check) {
                throw new ActionBlocked("{$product->name} is not checked yet. Check it first.");
            }

            if ($product->is_active !== $on) {
                $product->update(['is_active' => $on]);
                $this->audit->switched($by, $product, $on);
            }
        });
    }

    /** Marks a new stone or returned piece checked, so it shows on the website and the inquiry form. */
    public function check(Product $product, User $by): void
    {
        DB::transaction(function () use ($product, $by): void {
            $product = self::lock($product);

            if (! $product->needs_check) {
                throw new ActionBlocked("{$product->name} is already checked.");
            }

            $product->update(['needs_check' => false, 'is_active' => true]);
            $this->audit->checked($by, $product);
        });
    }

    /** Archives a product nothing uses. One on an inquiry, in stock or priced is switched off instead. */
    public function archive(Product $product, User $by): void
    {
        DB::transaction(function () use ($product, $by): void {
            $product = self::lock($product);
            $usage = self::usage($product);

            if ($usage !== null) {
                throw new ActionBlocked("{$product->name} cannot be archived: {$usage}. Switch it off instead.");
            }

            $this->audit->archived($by, $product, $product->name);
            $product->update(['archived_at' => now(), 'is_active' => false]);
        });
    }

    /** What uses a product, or null when nothing does. */
    public static function usage(Product $product): ?string
    {
        return match (true) {
            InquiryItem::query()->where('product_id', $product->id)->exists() => 'inquiries have it',
            StockItem::query()->where('product_id', $product->id)->exists() => 'it is in the inventory',
            ProjectSupply::query()->where('product_id', $product->id)->exists() => 'projects use it',
            ProductPrice::query()->whereIn('product_variant_id', $product->variants()->select('id'))->exists() => 'it is on the price list',
            $product->finishedProjects()->whereNull('archived_at')->exists() => 'finished projects show it',
            default => null,
        };
    }

    /** @param  array<string, mixed>  $data */
    private function details(Product $product, array $data): void
    {
        if ($product->type === ProductType::Stone) {
            $product->stone()->updateOrCreate([], [
                'stone_type_id' => $data['stone_type_id'],
                'origin' => $data['origin'],
                'size_note' => $data['size_note'] ?? null,
            ]);
            $this->variants($product, array_values((array) ($data['variants'] ?? [])));
        }

        if ($product->type === ProductType::Furniture) {
            $product->furniture()->updateOrCreate([], [
                'furniture_type_id' => $data['furniture_type_id'],
                'table_shape_option_id' => $data['table_shape_option_id'] ?? null,
                'table_base_design_option_id' => $data['table_base_design_option_id'] ?? null,
            ]);
        }

        $product->unsetRelations();
    }

    /**
     * Its size rows, changed in place, so prices and stock keep pointing at
     * them. A row taken off is removed only when nothing uses it.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function variants(Product $product, array $rows): void
    {
        // Out of the way first, as each position is held once.
        $product->variants()->update(['position' => DB::raw('position + 1000')]);
        $existing = $product->variants()->get()->keyBy('id');
        $kept = [];

        foreach ($rows as $position => $row) {
            $variant = $existing->get((int) ($row['id'] ?? 0)) ?? new ProductVariant(['product_id' => $product->id]);
            $variant->fill([
                'size_id' => $row['size_id'] ?? null,
                'thickness_id' => $row['thickness_id'] ?? null,
                'position' => $position,
            ])->save();
            $kept[] = $variant->id;
        }

        $position = count($rows);

        foreach ($existing->except($kept) as $variant) {
            $isUsed = ProductPrice::query()->where('product_variant_id', $variant->id)->exists()
                || StockItem::query()->where('product_variant_id', $variant->id)->exists();

            $isUsed ? $variant->update(['position' => $position++]) : $variant->delete();
        }
    }

    /**
     * Its thumbnail first, then its gallery.
     *
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $gallery
     */
    private function images(Product $product, User $by, array $data, ?UploadedFile $thumbnail, array $gallery): void
    {
        $images = $product->images()->get();
        $cover = $thumbnail !== null ? $this->files->store($thumbnail, 'products', $by)->id : $images->first()?->file_id;
        $keep = array_map(intval(...), Arr::wrap($data['gallery'] ?? []));
        $files = [
            ...($cover === null ? [] : [$cover]),
            ...$images->skip(1)->filter(fn (ProductImage $image): bool => in_array($image->id, $keep, true))
                ->sortBy(fn (ProductImage $image): int => (int) array_search($image->id, $keep, true))
                ->pluck('file_id')->all(),
            ...array_map(fn (UploadedFile $file): int => $this->files->store($file, 'products', $by)->id, $gallery),
        ];

        $product->images()->delete();

        foreach ($files as $position => $file) {
            $product->images()->create(['file_id' => $file, 'position' => $position]);
        }
    }

    /** @return array<string, mixed> What the audit log compares. */
    private static function snapshot(Product $product): array
    {
        $product->load(['brand', 'stone.stoneType', 'furniture.furnitureType', 'variants.size', 'variants.thickness', 'images']);
        $shapes = self::shapes()->union(self::baseDesigns());

        return [
            'name' => $product->name,
            'brand' => $product->brand?->name,
            'description' => $product->description,
            'stone_type' => $product->stone?->stoneType->name,
            'origin' => $product->stone?->origin,
            'size_note' => $product->stone?->size_note,
            'sizes' => $product->variants->map(fn (ProductVariant $variant): string => $variant->size === null
                ? 'No set size'.($variant->thickness === null ? '' : ', '.$variant->thickness->label())
                : $variant->size->label().', '.$variant->thickness?->label())->implode('; '),
            'furniture_type' => $product->furniture?->furnitureType->name,
            'table_shape' => $shapes->get((int) $product->furniture?->table_shape_option_id),
            'table_base_design' => $shapes->get((int) $product->furniture?->table_base_design_option_id),
            'images' => $product->images->pluck('file_id')->implode(', '),
            'switched_on' => $product->is_active,
        ];
    }

    /**
     * Choices of the questions picked out, without a custom or "advise me" one, by option id.
     *
     * @param  callable(Builder<DetailField>): mixed  $questions
     * @return Collection<int, string>
     */
    private static function options(callable $questions, bool $withQuestion): Collection
    {
        return DetailFieldOption::query()
            ->whereNull('archived_at')
            ->whereHas('question', fn (Builder $question) => $questions($question->whereNull('archived_at')))
            ->whereHas('choice', fn (Builder $choice) => $choice->whereNull('archived_at')
                ->where(fn (Builder $kind) => $kind->whereNull('kind')->orWhereNotIn('kind', [ChoiceKind::Custom, ChoiceKind::Advisory])))
            ->with(['question', 'choice'])
            ->orderBy('detail_field_id')->orderBy('sort_order')
            ->get()
            ->mapWithKeys(fn (DetailFieldOption $option): array => [$option->id => $withQuestion ? "{$option->question->name}: {$option->choice->name}" : $option->choice->name]);
    }

    private static function lock(Product $product): Product
    {
        $locked = Product::query()->whereNull('archived_at')->whereIn('type', [ProductType::Stone, ProductType::Furniture])->lockForUpdate()->find($product->id);

        if ($locked === null) {
            throw new ActionBlocked("{$product->name} is archived.");
        }

        return $locked;
    }

    /** @return array<string, list<array{value: string, label: string}>> The lists the drawer picks from. */
    public static function choices(): array
    {
        $pick = fn (Collection $items): array => array_values($items->map(fn (string $label, int $id): array => ['value' => (string) $id, 'label' => $label])->all());

        return [
            'stone_types' => $pick(StoneType::query()->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')),
            'furniture_types' => $pick(FurnitureType::query()->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')),
            'shapes' => $pick(self::shapes()),
            'base_designs' => $pick(self::baseDesigns()),
        ];
    }
}
