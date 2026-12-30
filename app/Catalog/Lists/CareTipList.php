<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
use App\Models\CareTip;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * How to look after a stone, as its stone type's pages list it.
 *
 * @extends CatalogListDefinition<CareTip>
 */
class CareTipList extends CatalogListDefinition
{
    protected ?string $usedColumn = 'stone_types_count';

    public function title(): string
    {
        return 'Care tips';
    }

    public function singular(): string
    {
        return 'care tip';
    }

    public function subtitle(): string
    {
        return 'How to look after a stone, as its type’s pages list it.';
    }

    public function model(): string
    {
        return CareTip::class;
    }

    public function query(string $search): Builder
    {
        return self::search($this->live(), $search, ['tip'])
            ->withCount(['stoneTypes' => fn (Builder $types) => $types->whereNull('stone_types.archived_at')])
            ->orderBy('tip');
    }

    public function columns(): array
    {
        return ['Stone types'];
    }

    public function fields(): array
    {
        return [
            ['name' => 'tip', 'label' => 'Tip', 'type' => 'textarea', 'required' => true, 'max' => 255],
        ];
    }

    public function rules(?Model $item): array
    {
        return ['tip' => ['required', 'string', 'max:255', $this->uniqueName($item, 'tip')]];
    }

    public function name(Model $item): string
    {
        return $item->tip;
    }

    public function row(Model $item): array
    {
        return [
            'cells' => [(string) $item->getAttribute('stone_types_count')],
            'facts' => [['Stone types', (string) $item->getAttribute('stone_types_count')]],
            'values' => ['tip' => $item->tip],
        ];
    }

    public function fill(Model $item, array $data): void
    {
        $item->tip = (string) self::text($data, 'tip');
    }

    protected function offText(Model $item): string
    {
        return 'It leaves the stone pages and cannot be picked for a stone type any more.';
    }

    public function usage(Model $item): ?string
    {
        return self::uses((int) $item->getAttribute('stone_types_count'), 'stone type');
    }

    public function snapshot(Model $item): array
    {
        return ['tip' => $item->tip, 'switched_on' => $item->is_active];
    }
}
