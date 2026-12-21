<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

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
     * @param  LengthAwarePaginator<int, covariant Model>  $rows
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
