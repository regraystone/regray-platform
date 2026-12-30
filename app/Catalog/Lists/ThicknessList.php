<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
use App\Enums\ProductType;
use App\Models\ProductVariant;
use App\Models\Thickness;
use App\Support\Measurement;
use App\Support\SlabSizes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The thicknesses a stone can be cut in, one row each.
 *
 * @extends CatalogListDefinition<Thickness>
 */
class ThicknessList extends CatalogListDefinition
{
    protected ?string $usedColumn = 'stones_count';

    public const array UNITS = ['mm', 'cm', 'in'];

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
                ->whereHas('product', fn (Builder $product) => $product->where('type', ProductType::Stone)->whereNull('archived_at')),
                'archived_count' => ProductVariant::query()->selectRaw('count(distinct product_id)')->whereColumn('thickness_id', 'thicknesses.id')
                    ->whereHas('product', fn (Builder $product) => $product->whereNotNull('archived_at'))])
            ->orderBy('unit')->orderBy('value');
    }

    public function columns(): array
    {
        return ['Stones that use it'];
    }

    public function fields(): array
    {
        return [
            ['name' => 'value', 'label' => 'Thickness', 'type' => 'number', 'width' => 'half', 'required' => true, 'step' => '0.01'],
            ['name' => 'unit', 'label' => 'Unit', 'type' => 'select', 'width' => 'half', 'required' => true, 'options' => array_map(fn (string $unit): array => ['value' => $unit, 'label' => $unit], self::UNITS)],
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

        if (! SlabSizes::isThickness((float) $data['value'] * SlabSizes::MILLIMETRES[$data['unit']])) {
            $validator->errors()->add('value', 'A slab cannot be this thick. Check the unit.');
        } elseif ($taken) {
            $validator->errors()->add('value', 'This thickness is already on the list, maybe an archived one.');
        }
    }

    public function name(Model $item): string
    {
        return $item->label();
    }

    public function row(Model $item): array
    {
        return [
            'cells' => [(string) $item->getAttribute('stones_count')],
            'facts' => [['Stones that use it', (string) $item->getAttribute('stones_count')]],
            'values' => ['value' => Measurement::number($item->value), 'unit' => $item->unit],
        ];
    }

    public function fill(Model $item, array $data): void
    {
        $item->fill(['value' => (string) $data['value'], 'unit' => (string) $data['unit']]);
    }

    /** An archived stone keeps it too, since the stone can be restored. */
    public function usage(Model $item): ?string
    {
        return self::uses((int) $item->getAttribute('stones_count'), 'stone') ?? self::uses((int) $item->getAttribute('archived_count'), 'archived stone');
    }

    public function snapshot(Model $item): array
    {
        return ['thickness' => $item->label(), 'switched_on' => $item->is_active];
    }
}
