<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
use App\Enums\ProductType;
use App\Models\ProductVariant;
use App\Models\Thickness;
use App\Support\Measurement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The thicknesses a stone can be cut in, one row each. One no stone uses is
 * removed when it is archived, as it holds nothing else.
 *
 * @extends CatalogListDefinition<Thickness>
 */
class ThicknessList extends CatalogListDefinition
{
    public const array UNITS = ['mm', 'cm', 'in'];

    public bool $keepsArchived = false;

    public function title(): string
    {
        return 'Thicknesses';
    }

    public function singular(): string
    {
        return 'thickness';
    }

    public function subtitle(): string
    {
        return 'The thicknesses a stone can be cut in.';
    }

    public function model(): string
    {
        return Thickness::class;
    }

    public function query(string $search): Builder
    {
        return $this->live()
            ->when($search !== '', fn (Builder $query) => $query->whereRaw("concat(trim_scale(value), ' ', unit) ilike ?", ['%'.addcslashes($search, '%_\\').'%']))
            ->select('thicknesses.*')
            ->addSelect(['stones_count' => ProductVariant::query()->selectRaw('count(distinct product_id)')->whereColumn('thickness_id', 'thicknesses.id')
                ->whereHas('product', fn (Builder $product) => $product->where('type', ProductType::Stone)->whereNull('archived_at'))])
            ->orderBy('unit')->orderBy('value');
    }

    public function columns(): array
    {
        return ['Stones'];
    }

    public function fields(): array
    {
        return [
            ['name' => 'value', 'label' => 'Thickness', 'type' => 'number', 'group' => 'Details', 'required' => true, 'step' => '0.01'],
            ['name' => 'unit', 'label' => 'Unit', 'type' => 'select', 'group' => 'Details', 'required' => true, 'options' => array_map(fn (string $unit): array => ['value' => $unit, 'label' => $unit], self::UNITS)],
        ];
    }

    public function rules(?Model $item): array
    {
        return [
            'value' => ['required', 'numeric', 'gt:0', 'max:9999'],
            'unit' => ['required', Rule::in(self::UNITS)],
        ];
    }

    public function messages(): array
    {
        return ['value.gt' => 'Enter a thickness above 0.'];
    }

    public function after(Validator $validator, ?Model $item): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $data = $validator->getData();
        $taken = Thickness::query()->where('value', $data['value'])->where('unit', $data['unit'])
            ->when($item !== null, fn (Builder $query) => $query->whereKeyNot($item?->id))->exists();

        if ($taken) {
            $validator->errors()->add('value', 'This thickness is already on the list.');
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
            'values' => ['value' => Measurement::number($item->value), 'unit' => $item->unit],
        ];
    }

    public function fill(Model $item, array $data): void
    {
        $item->fill(['value' => (string) $data['value'], 'unit' => (string) $data['unit']]);
    }

    public function usage(Model $item): ?string
    {
        $products = ProductVariant::query()->where('thickness_id', $item->id)->distinct()->count('product_id');

        return $products === 0 ? null : self::count($products, 'product').' come in it';
    }

    public function snapshot(Model $item): array
    {
        return ['thickness' => $item->label()];
    }
}
