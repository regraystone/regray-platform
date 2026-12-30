<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
use App\Models\Application;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Where a stone type suits, such as Kitchen islands, as its stones' pages list it.
 *
 * @extends CatalogListDefinition<Application>
 */
class ApplicationList extends CatalogListDefinition
{
    protected ?string $usedColumn = 'stone_types_count';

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
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'max' => 150],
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
            'cells' => [(string) $item->getAttribute('stone_types_count')],
            'facts' => [['Stone types', (string) $item->getAttribute('stone_types_count')]],
            'values' => ['name' => $item->name],
        ];
    }

    public function fill(Model $item, array $data): void
    {
        $item->name = (string) self::text($data, 'name');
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
        return ['name' => $item->name, 'switched_on' => $item->is_active];
    }
}
