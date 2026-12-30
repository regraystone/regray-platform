<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
use App\Models\FurnitureType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The kinds of furniture a piece is filed under, such as Dining Tables.
 *
 * @extends CatalogListDefinition<FurnitureType>
 */
class FurnitureTypeList extends CatalogListDefinition
{
    public bool $hasOrder = true;

    public ?string $slugColumn = 'slug';

    public function title(): string
    {
        return 'Furniture types';
    }

    public function singular(): string
    {
        return 'furniture type';
    }

    public function subtitle(): string
    {
        return 'The types of furniture a piece is filed under.';
    }

    public function model(): string
    {
        return FurnitureType::class;
    }

    public function query(string $search): Builder
    {
        return self::search($this->live(), $search)
            ->withCount(['furniture as pieces_count' => fn (Builder $pieces) => $pieces->whereHas('product', fn (Builder $product) => $product->whereNull('archived_at'))])
            ->orderBy('sort_order')->orderBy('name');
    }

    public function columns(): array
    {
        return ['Pieces', 'Order'];
    }

    public function fields(): array
    {
        return [
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'width' => 'half', 'required' => true, 'max' => 100],
            self::orderField(),
        ];
    }

    public function rules(?Model $item): array
    {
        return ['name' => ['required', 'string', 'max:100', $this->uniqueName($item)], ...$this->displayRules()];
    }

    public function name(Model $item): string
    {
        return $item->name;
    }

    public function row(Model $item): array
    {
        return [
            'cells' => [(string) $item->getAttribute('pieces_count'), (string) $item->sort_order],
            'facts' => [['Pieces', (string) $item->getAttribute('pieces_count')], ['Order', (string) $item->sort_order]],
            'values' => ['name' => $item->name, 'sort_order' => (string) $item->sort_order],
        ];
    }

    public function fill(Model $item, array $data): void
    {
        $item->name = (string) self::text($data, 'name');
        $this->fillDisplay($item, $data);
    }

    public function usage(Model $item): ?string
    {
        return self::uses((int) $item->getAttribute('pieces_count'), 'piece');
    }

    public function snapshot(Model $item): array
    {
        return ['name' => $item->name, 'sort_order' => $item->sort_order, 'switched_on' => $item->is_active];
    }
}
