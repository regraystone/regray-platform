<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

/** The pages of a staff list. */
final class Paging
{
    private const int SIZE = 10;

    /**
     * The page in the address, or the last one when the list became shorter.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return LengthAwarePaginator<int, TModel>
     */
    public static function of(Builder $query): LengthAwarePaginator
    {
        $total = $query->toBase()->getCountForPagination();
        $last = max(1, (int) ceil($total / self::SIZE));

        return $query->paginate(self::SIZE, page: min(Paginator::resolveCurrentPage(), $last), total: $total);
    }

    /**
     * The same for a list that is already loaded. `$name` is its page in the
     * address, when a page has two lists.
     *
     * @template TRow
     *
     * @param  Collection<int, TRow>  $rows
     * @return LengthAwarePaginator<int, TRow>
     */
    public static function slice(Collection $rows, string $name = 'page'): LengthAwarePaginator
    {
        $last = max(1, (int) ceil($rows->count() / self::SIZE));
        $page = min(Paginator::resolveCurrentPage($name), $last);

        return new LengthAwarePaginator($rows->forPage($page, self::SIZE)->values(), $rows->count(), self::SIZE, $page);
    }

    /**
     * @param  LengthAwarePaginator<int, covariant mixed>  $rows
     * @return array{page: int, last: int, from: int|null, to: int|null, total: int}
     */
    public static function present(LengthAwarePaginator $rows): array
    {
        return [
            'page' => $rows->currentPage(),
            'last' => $rows->lastPage(),
            'from' => $rows->firstItem(),
            'to' => $rows->lastItem(),
            'total' => $rows->total(),
        ];
    }
}
