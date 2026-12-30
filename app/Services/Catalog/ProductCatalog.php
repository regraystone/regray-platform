<?php

namespace App\Services\Catalog;

use App\Enums\ChoiceKind;
use App\Enums\ProductType;
use App\Exceptions\ActionBlocked;
use App\Models\DetailField;
use App\Models\DetailFieldOption;
use App\Models\InquiryItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProjectSupply;
use App\Models\StockItem;
use App\Models\StoneType;
use App\Models\User;
use App\Services\PriceList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes the stones and furniture on the website. New ones are added as stock,
 * by StockCatalog.
 */
class ProductCatalog
{
    /** The cover and 12 more. */
    public const int MOST_PHOTOS = 13;

    public function __construct(
        private readonly CatalogAudit $audit,
        private readonly CatalogFiles $files,
        private readonly PriceList $prices,
    ) {}

    /**
     * The table shapes a piece of furniture can have: the shape question's
     * choices, without a custom or "advise me" one, by option id.
     *
     * @param  bool  $archived  With the archived ones.
     * @return Collection<int, string>
     */
    public static function shapes(bool $archived = false): Collection
    {
        return self::options(fn (Builder $question) => $question->where('slug', DetailField::TABLE_SHAPE), false, $archived);
    }

    /**
     * The table base designs, from each base design question, by option id.
     *
     * @param  bool  $archived  With the archived ones.
     * @return Collection<int, string>
     */
    public static function baseDesigns(bool $archived = false): Collection
    {
        return self::options(fn (Builder $question) => $question->where('slug', 'like', 'table_base_design%'), true, $archived);
    }

    /**
     * The other products of its type with this name, archived ones too. A
     * returned piece can share the name of any other, so it never counts.
     *
     * @return Builder<Product>
     */
    public static function namesakes(Product $product, string $name): Builder
    {
        return Product::query()->whereKeyNot($product->id)->where('type', $product->type)
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->whereDoesntHave('furniture', fn (Builder $furniture) => $furniture->where('is_finished', true))
            ->when($product->furniture?->is_finished, fn (Builder $query) => $query->whereRaw('false'));
    }

    /** @param  array<string, mixed>  $data  The window's checked values. */
    public function update(Product $product, User $by, array $data): void
    {
        DB::transaction(function () use ($product, $by, $data): void {
            $product = self::lock($product);
            $before = self::snapshot($product);
            $product->update([
                'name' => $data['name'],
                'brand_id' => $data['brand_id'] ?? null,
                'description' => $data['description'] ?? null,
            ]);
            $this->details($product, $by, $data);
            $this->images($product, $by, $data);
            $this->audit->updated($by, $product, $before, self::snapshot($product));
        });
    }

    public function switch(Product $product, User $by, bool $on): void
    {
        DB::transaction(function () use ($product, $by, $on): void {
            $product = self::lock($product);

            if ($on && $product->furniture?->is_finished && StockItem::query()->where('product_id', $product->id)->whereNull('archived_at')->doesntExist()) {
                throw new ActionBlocked("{$product->name} is no longer in the inventory, so it cannot be shown on the website.");
            }

            if ($product->is_active !== $on) {
                $product->update(['is_active' => $on]);
                $this->audit->switched($by, $product, $on, $product->name);
            }
        });
    }

    /** Archives a product nothing uses. One on an inquiry or in stock is switched off instead. */
    public function archive(Product $product, User $by): void
    {
        DB::transaction(function () use ($product, $by): void {
            $product = self::lock($product);
            $usage = self::usage([$product->id])->get($product->id);

            if ($usage !== null) {
                throw new ActionBlocked("{$usage}, so {$product->name} cannot be archived.");
            }

            $this->audit->archived($by, $product, $product->name);
            $product->update(['archived_at' => now(), 'is_active' => false]);
        });
    }

    /**
     * What uses these products, by product id. One that nothing uses is left out.
     *
     * @param  array<int, int>  $products
     * @return Collection<int, string>
     */
    public static function usage(array $products): Collection
    {
        $uses = [
            'Inquiries have it' => InquiryItem::query()->whereIn('product_id', $products)->pluck('product_id'),
            'It is in stock' => StockItem::query()->whereIn('product_id', $products)->whereNull('archived_at')->pluck('product_id'),
            'Projects use it' => ProjectSupply::query()->whereIn('product_id', $products)->pluck('product_id'),
            'Projects on the website show it' => Product::query()->whereKey($products)
                ->whereHas('finishedProjects', fn (Builder $project) => $project->whereNull('archived_at'))->pluck('id'),
        ];
        $found = new Collection;

        foreach ($uses as $text => $ids) {
            $found = $found->union($ids->unique()->mapWithKeys(fn (int $id): array => [$id => $text]));
        }

        return $found;
    }

    /** @param  array<string, mixed>  $data */
    private function details(Product $product, User $by, array $data): void
    {
        if ($product->type === ProductType::Stone) {
            $this->checkFinishes($product, (int) $data['stone_type_id']);
            $product->stone()->updateOrCreate([], [
                'stone_type_id' => $data['stone_type_id'],
                'origin' => $data['origin'],
                'size_note' => $data['size_note'] ?? null,
            ]);
            $this->variants($product, $by, array_values((array) ($data['variants'] ?? [])));
        }

        if ($product->type === ProductType::Furniture) {
            $product->furniture()->updateOrCreate([], [
                'furniture_type_id' => $data['furniture_type_id'],
                'table_shape_option_id' => $data['table_shape_option_id'] ?? null,
                'table_base_design_option_id' => $data['table_base_design_option_id'] ?? null,
            ]);

            // Furniture has no sizes, so one row with no size holds its price.
            if (filled($data['price'] ?? null) || $product->variants()->exists()) {
                $this->prices->set($by, $product->variants()->firstOrCreate([], ['position' => 0]), $data['price'] ?? null, $data['unit'] ?? null);
            }
        }

        $product->unsetRelations();
    }

    /** Its type cannot change to one that does not come in the finish of a piece in stock. */
    private function checkFinishes(Product $product, int $typeId): void
    {
        if ($typeId === $product->stone?->stone_type_id) {
            return;
        }

        $type = StoneType::query()->findOrFail($typeId);
        $misfit = StockItem::query()->with('finish')->where('product_id', $product->id)->whereNull('archived_at')
            ->whereNotNull('finish_id')->whereNotIn('finish_id', $type->finishes()->select('finishes.id'))->orderBy('id')->first();

        if ($misfit !== null) {
            throw ValidationException::withMessages(['stone_type_id' => "{$misfit->title()} is {$misfit->finish?->name}, which {$type->name} does not come in."]);
        }
    }

    /**
     * Its size rows with their prices, changed in place, so prices and stock
     * keep pointing at them. A row taken off goes with its prices, unless
     * stock is kept in it.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function variants(Product $product, User $by, array $rows): void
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
            $this->prices->set($by, $variant, $row['price'] ?? null, $row['unit'] ?? null);
            $kept[] = $variant->id;
        }

        $position = count($rows);

        foreach ($existing->except($kept) as $variant) {
            if (StockItem::query()->where('product_variant_id', $variant->id)->exists()) {
                $variant->update(['position' => $position++]);

                continue;
            }

            $variant->prices()->delete();
            $variant->delete();
        }
    }

    /**
     * Its photos, the cover first.
     *
     * @param  array<string, mixed>  $data
     */
    private function images(Product $product, User $by, array $data): void
    {
        $saved = $product->images()->pluck('file_id')->unique()->values();
        $files = $this->files->photos($saved, $data, self::MOST_PHOTOS, 'products', $by);

        if ($files === $saved->all()) {
            return;
        }

        $product->images()->delete();

        foreach ($files as $position => $file) {
            $product->images()->create(['file_id' => $file, 'position' => $position]);
        }
    }

    /** @return array<string, mixed> What the audit log compares. */
    private static function snapshot(Product $product): array
    {
        $product->load(['brand', 'stone.stoneType', 'furniture.furnitureType', 'variants.size', 'variants.thickness', 'variants.prices', 'images']);
        $shapes = self::shapes(true)->union(self::baseDesigns(true));
        $isStone = $product->type === ProductType::Stone;
        $price = fn (?ProductVariant $variant): ?string => $variant === null ? null : PriceList::text(PriceList::current($variant->prices));

        return [
            'name' => $product->name,
            'brand' => $product->brand?->name,
            'description' => $product->description,
            'stone_type' => $product->stone?->stoneType->name,
            'origin' => $product->stone?->origin,
            'size_note' => $product->stone?->size_note,
            'sizes' => $isStone ? $product->variants->map(fn (ProductVariant $variant): string => collect([
                $variant->size?->label() ?? 'No set size', $variant->thickness?->label(), $price($variant),
            ])->filter()->implode(', '))->implode('; ') : null,
            'price' => $isStone ? null : $price($product->variants->first()),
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
     * @param  bool  $archived  With the archived ones.
     * @return Collection<int, string>
     */
    private static function options(callable $questions, bool $withQuestion, bool $archived): Collection
    {
        return DetailFieldOption::query()
            ->when(! $archived, fn (Builder $query) => $query->whereNull('archived_at'))
            ->whereHas('question', fn (Builder $question) => $questions($question->when(! $archived, fn (Builder $query) => $query->whereNull('archived_at'))))
            ->whereHas('choice', fn (Builder $choice) => $choice->when(! $archived, fn (Builder $query) => $query->whereNull('archived_at'))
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

    /** @return array<string, list<array{value: string, label: string, off: bool}>> The table details a window picks from. An archived one is `off`, for the furniture that has it. */
    public static function choices(): array
    {
        $pick = fn (Collection $all, Collection $offered): array => array_values($all->map(fn (string $label, int $id): array => ['value' => (string) $id, 'label' => $label, 'off' => ! $offered->has($id)])->all());

        return ['shapes' => $pick(self::shapes(true), self::shapes()), 'base_designs' => $pick(self::baseDesigns(true), self::baseDesigns())];
    }
}
