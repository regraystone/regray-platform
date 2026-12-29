<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
use App\Models\CareTip;
use App\Models\StoneType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Where a stone type suits, such as Kitchen islands, as its stones' pages list it.
 *
 * @extends CatalogListDefinition<CareTip>
 */
class CareTipList extends CatalogListDefinition
{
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
        return 'How to care for a stone, as its stone type’s pages list it.';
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
            ['name' => 'tip', 'label' => 'Tip', 'type' => 'textarea', 'group' => 'Identity', 'required' => true, 'max' => 255, 'hint' => 'One sentence, such as Wipe spills right away.'],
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
            'cells' => [self::count((int) $item->getAttribute('stone_types_count'), 'stone type')],
            'values' => ['tip' => $item->tip],
        ];
    }

    public function fill(Model $item, array $data): void
    {
        $item->tip = (string) self::text($data, 'tip');
    }

    public function usage(Model $item): ?string
    {
        $types = StoneType::query()->whereNull('archived_at')->whereHas('careTips', fn (Builder $any) => $any->whereKey($item->id))->count();

        return $types === 0 ? null : self::count($types, 'stone type').' list it';
    }

    public function snapshot(Model $item): array
    {
        return ['tip' => $item->tip];
    }
}
