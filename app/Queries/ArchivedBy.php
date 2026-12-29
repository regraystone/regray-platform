<?php

namespace App\Queries;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Who archived the items of a page, from the audit log. */
class ArchivedBy
{
    /**
     * The name of who archived each item last, by the item's id.
     *
     * @param  class-string<Model>  $model
     * @param  Collection<int, covariant Model>  $items
     * @return Collection<int, string|null>
     */
    public static function names(string $model, Collection $items): Collection
    {
        $ids = $items->filter(fn (Model $item): bool => $item->getAttribute('archived_at') !== null)->map(fn (Model $item): int => (int) $item->getKey());

        return $ids->isEmpty() ? new Collection : AuditLog::query()->with('user')
            ->where('subject_type', (new $model)->getMorphClass())->whereIn('subject_id', $ids->all())
            ->whereIn('event', ['catalog.archived', 'furniture.archived', 'holiday.archived'])
            ->orderBy('created_at')->orderBy('id')->get()
            ->mapWithKeys(fn (AuditLog $log): array => [(int) $log->subject_id => $log->user?->name])->toBase();
    }
}
