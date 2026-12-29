<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
use App\Models\Application;
use App\Models\StoneType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Where a stone type suits, such as Kitchen islands, as its stones' pages list it.
 *
 * @extends CatalogListDefinition<Application>
 */
class ApplicationList extends CatalogListDefinition
{
    public function title(): string
    {
        return 'Applications';
    }

    public function singular(): string
    {
        return 'application';
    }

    public function subtitle(): string
    {
        return 'Where a stone type suits, as its stones’ pages list it.';
    }

    public function model(): string
    {
        return Application::class;
    }

    public function query(string $search): Builder
    {
        return self::search($this->live(), $search)
            ->withCount(['stoneTypes' => fn (Builder $types) => $types->whereNull('stone_types.archived_at')])
            ->orderBy('name');
    }

    public function columns(): array
    {
        return ['Stone types'];
    }

    public function fields(): array
    {
        return [
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'group' => 'Identity', 'required' => true, 'max' => 150, 'hint' => 'Such as Kitchen islands.'],
        ];
    }

    public function rules(?Model $item): array
    {
        return ['name' => ['required', 'string', 'max:150', $this->uniqueName($item)]];
    }

    public function name(Model $item): string
    {
        return $item->name;
    }

    public function row(Model $item): array
    {
        return [
            'cells' => [self::count((int) $item->getAttribute('stone_types_count'), 'stone type')],
            'values' => ['name' => $item->name],
        ];
    }

    public function fill(Model $item, array $data): void
    {
        $item->name = (string) self::text($data, 'name');
    }

    public function usage(Model $item): ?string
    {
        $types = StoneType::query()->whereNull('archived_at')->whereHas('applications', fn (Builder $any) => $any->whereKey($item->id))->count();

        return $types === 0 ? null : self::count($types, 'stone type').' list it';
    }

    public function snapshot(Model $item): array
    {
        return ['name' => $item->name];
    }
}
