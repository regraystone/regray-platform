<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
use App\Enums\ProductType;
use App\Models\ProductVariant;
use App\Models\Size;
use App\Support\Measurement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The slab sizes a stone can come in, one row each. A size no stone uses is
 * removed when it is archived, as it holds nothing else.
 *
 * @extends CatalogListDefinition<Size>
 */
class SizeList extends CatalogListDefinition
{
    public const array UNITS = ['cm', 'm', 'mm', 'in', 'ft'];

    public bool $keepsArchived = false;

    public function title(): string
    {
        return 'Sizes';
    }

    public function singular(): string
    {
        return 'size';
    }

    public function subtitle(): string
    {
        return 'The slab sizes a stone can come in.';
    }

    public function model(): string
    {
        return Size::class;
    }

    public function query(string $search): Builder
    {
        return $this->live()
            ->when($search !== '', fn (Builder $query) => $query->whereRaw("concat(trim_scale(width), ' x ', trim_scale(length), ' ', unit) ilike ?", ['%'.addcslashes($search, '%_\\').'%']))
            ->select('sizes.*')
            ->addSelect(['stones_count' => ProductVariant::query()->selectRaw('count(distinct product_id)')->whereColumn('size_id', 'sizes.id')
                ->whereHas('product', fn (Builder $product) => $product->where('type', ProductType::Stone)->whereNull('archived_at'))])
            ->orderBy('unit')->orderBy('width')->orderBy('length');
    }

    public function columns(): array
    {
        return ['Stones'];
    }

    public function fields(): array
    {
        return [
            ['name' => 'width', 'label' => 'Width', 'type' => 'number', 'group' => 'Details', 'required' => true, 'step' => '0.01'],
            ['name' => 'length', 'label' => 'Length', 'type' => 'number', 'group' => 'Details', 'required' => true, 'step' => '0.01'],
            ['name' => 'unit', 'label' => 'Unit', 'type' => 'select', 'group' => 'Details', 'required' => true, 'options' => array_map(fn (string $unit): array => ['value' => $unit, 'label' => $unit], self::UNITS)],
        ];
    }

    public function rules(?Model $item): array
    {
        return [
            'width' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'length' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'unit' => ['required', Rule::in(self::UNITS)],
        ];
    }

    public function messages(): array
    {
        return ['width.gt' => 'Enter a width above 0.', 'length.gt' => 'Enter a length above 0.'];
    }

    public function after(Validator $validator, ?Model $item): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $data = $validator->getData();
        $taken = Size::query()->where('width', $data['width'])->where('length', $data['length'])->where('unit', $data['unit'])
            ->when($item !== null, fn (Builder $query) => $query->whereKeyNot($item?->id))->exists();

        if ($taken) {
            $validator->errors()->add('width', 'This size is already on the list.');
        }
    }

    public function name(Model $item): string
    {
        return $item->label();
    }

    public function row(Model $item): array
    {
        return [
            'cells' => [self::count((int) $item->getAttribute('stones_count'), 'stone')],
            'values' => ['width' => Measurement::number($item->width), 'length' => Measurement::number($item->length), 'unit' => $item->unit],
        ];
    }

    public function fill(Model $item, array $data): void
    {
        $item->fill(['width' => (string) $data['width'], 'length' => (string) $data['length'], 'unit' => (string) $data['unit']]);
    }

    public function usage(Model $item): ?string
    {
        $products = ProductVariant::query()->where('size_id', $item->id)->distinct()->count('product_id');

        return $products === 0 ? null : self::count($products, 'product').' come in it';
    }

    public function snapshot(Model $item): array
    {
        return ['size' => $item->label()];
    }
}
