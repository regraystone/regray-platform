<?php

namespace App\Catalog;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/** What the forms of the catalog pick from a list. One that is switched off stays only where it already is. */
final class Offered
{
    /** @param  array<array-key, int|string|null>  $has  The ids the item has already. */
    public static function rule(string $table, array $has = []): Exists
    {
        return Rule::exists($table, 'id')->whereNull('archived_at')
            ->where(fn (Builder $query) => $query->where('is_active', true)->orWhereIn('id', array_filter($has)));
    }

    /**
     * The list for a dropdown or tick boxes. The page hides an `off` one, unless it is picked already.
     *
     * @template TModel of Model
     *
     * @param  EloquentBuilder<TModel>  $query
     * @param  callable(TModel): string  $label
     * @return list<array{value: string, label: string, off: bool}>
     */
    public static function options(EloquentBuilder $query, callable $label): array
    {
        return array_values($query->whereNull('archived_at')->get()->map(fn (Model $item): array => [
            'value' => (string) $item->getKey(), 'label' => $label($item), 'off' => ! $item->getAttribute('is_active'),
        ])->all());
    }
}
