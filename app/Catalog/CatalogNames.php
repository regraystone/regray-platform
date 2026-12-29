<?php

namespace App\Catalog;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Names in the catalog are unique ignoring case, and a slug is made from the name once. */
final class CatalogNames
{
    /**
     * Whether another row, archived ones too, has this name, ignoring case.
     *
     * @param  class-string<Model>  $model
     * @param  literal-string  $column
     */
    public static function taken(string $model, string $name, mixed $except = null, string $column = 'name'): bool
    {
        return $model::query()
            ->whereRaw('lower('.$column.') = ?', [mb_strtolower(trim($name))])
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))
            ->exists();
    }

    /**
     * A slug for a new row that no other has: "aurora-gold", or "aurora-gold-2".
     * Two people adding the same name wait for each other until the transaction ends.
     *
     * @param  class-string<Model>  $model
     */
    public static function freeSlug(string $model, string $name, int $max = 100, string $separator = '-'): string
    {
        $base = Str::limit(Str::slug($name, $separator), $max - 4, '') ?: 'item';
        $table = (new $model)->getTable();
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["{$table}-slug:{$base}"]);
        $slug = $base;

        for ($i = 2; $model::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}{$separator}{$i}";
        }

        return $slug;
    }
}
