<?php

namespace App\Queries;

use App\Models\Client;
use App\Services\ClientLinks;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Every client on file, for the Administrator. */
class ClientList
{
    /** The tabs above the list. */
    public const array TABS = ['all', 'link', 'none'];

    /** The first is the default. */
    public const array SORTS = ['needs' => 'Needs you first', 'newest' => 'Newest first', 'name' => 'Name'];

    public function __construct(private readonly ClientLinks $links) {}

    /**
     * The new account each record matches, by the id of the record.
     *
     * @return Collection<int, array{record: Client, account: Client, by: non-empty-list<string>}>
     */
    public function matches(): Collection
    {
        // A record can match more than one account. They are checked one at a time, the newest account first.
        $matches = $this->links->waiting()->reverse()->keyBy(fn (array $match): int => $match['record']->id);
        (new EloquentCollection($matches->pluck('account')->all()))->loadMissing(['inquiries', 'teamChat']);

        return $matches;
    }

    /**
     * @param  list<int>  $toLink  The records an account matches.
     * @return LengthAwarePaginator<int, Client>
     */
    public function page(string $tab, string $search, string $sort, array $toLink): LengthAwarePaginator
    {
        return Paging::of($this->tab($tab, $toLink)
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->with(['contacts', 'user', 'lead.owner', 'inquiries.conversation', 'inquiries.staff.user', 'teamChat'])
            ->when($sort === 'needs' && $toLink !== [], fn (Builder $query) => $query
                ->orderByRaw('(id in ('.implode(',', array_fill(0, count($toLink), '?')).')) desc', $toLink))
            ->when($sort === 'name', fn (Builder $query) => $query->orderBy('full_name'))
            ->latest()->latest('id'));
    }

    /**
     * @param  list<int>  $toLink
     * @return array<string, int>
     */
    public function counts(array $toLink): array
    {
        return array_combine(self::TABS, array_map(fn (string $tab): int => $this->tab($tab, $toLink)->count(), self::TABS));
    }

    /**
     * @param  list<int>  $toLink
     * @return Builder<Client>
     */
    private function tab(string $tab, array $toLink): Builder
    {
        return match ($tab) {
            'link' => Client::query()->whereKey($toLink),
            'none' => Client::query()->whereNull('user_id'),
            default => Client::query(),
        };
    }
}
