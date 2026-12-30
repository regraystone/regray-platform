<?php

namespace App\Queries;

use App\Enums\InquiryStatus;
use App\Enums\LoyaltyEntryType;
use App\Models\Client;
use App\Models\LoyaltyEntry;
use App\Support\LocalTime;
use App\Support\Paging;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Each client with their lifetime purchases, their points and the tier they are in. */
class LoyaltyClients
{
    /** The first is the default. */
    public const array SORTS = ['points' => 'Most points', 'newest' => 'Newest first', 'name' => 'Name'];

    /** The total before VAT of the revision in force. */
    private const string BEFORE_VAT = "(select round(q.total * 100 / (100 + q.vat_rate), 2) from quotations q join quotation_responses a on a.quotation_id = q.id and a.decision = 'approved' where q.inquiry_id = inquiries.id order by q.revision desc limit 1)";

    public function __construct(private readonly Settings $settings) {}

    /**
     * Lifetime purchases are the totals before VAT of the inquiries that are
     * completed and fully paid.
     *
     * shortcut: worked out for every client each time, keep the sum on the client once there are tens of thousands.
     *
     * @return Builder<Client>
     */
    public function query(): Builder
    {
        $lifetime = Client::query()->select('clients.*')
            ->selectRaw('(select coalesce(sum('.self::BEFORE_VAT.'), 0) from inquiries where inquiries.client_id = clients.id and inquiries.status = ? and '.AccountingWork::NET.' >= '.AccountingWork::TOTAL.') as lifetime', [InquiryStatus::Completed->value])
            ->selectRaw('(select coalesce(sum(e.points), 0) from loyalty_entries e where e.client_id = clients.id) as points');
        $tiers = Client::query()->fromSub($lifetime, 'clients')->select('clients.*')
            ->selectRaw('(select t.id from loyalty_tiers t where t.archived_at is null and t.lifetime_from <= clients.lifetime order by t.lifetime_from desc limit 1) as tier_id');

        return Client::query()->fromSub($tiers, 'clients');
    }

    /**
     * Clients with purchases or points. A search also finds the others, so
     * points they had in Regray can be entered.
     *
     * @return LengthAwarePaginator<int, Client>
     */
    public function page(string $search, ?int $tier, string $sort): LengthAwarePaginator
    {
        return Paging::of($this->query()
            ->when($search !== '', fn (Builder $query) => $query->search($search), fn (Builder $query) => $query
                ->where(fn (Builder $any) => $any->where('lifetime', '>', 0)->orWhereExists(fn ($entry) => $entry->from('loyalty_entries')->whereColumn('loyalty_entries.client_id', 'clients.id'))))
            ->when($tier !== null, fn (Builder $query) => $query->where('tier_id', $tier))
            ->with(['contacts', 'user'])
            ->when($sort === 'points', fn (Builder $query) => $query->orderByDesc('points'))
            ->when($sort === 'name', fn (Builder $query) => $query->orderBy('full_name'))
            ->when($sort === 'newest', fn (Builder $query) => $query->latest())
            ->latest('id'));
    }

    /** @return Collection<int, int>  The clients of each tier, by its id. */
    public function perTier(): Collection
    {
        return $this->query()->toBase()->selectRaw('tier_id, count(*) as clients')->groupBy('tier_id')->pluck('clients', 'tier_id')->map(fn (mixed $count): int => (int) $count);
    }

    /** @return array{points: int, ready: int, earned: int, earned_orders: int, used: int, used_orders: int} */
    public function figures(): array
    {
        $month = LoyaltyEntry::query()->where('created_at', '>=', LocalTime::now()->startOfMonth()->utc())->toBase()
            ->selectRaw('type, abs(sum(points)) as points, count(*) as orders')->groupBy('type')->get()->keyBy('type');
        $of = fn (LoyaltyEntryType $type, string $column): int => (int) ($month->get($type->value)->{$column} ?? 0);

        return [
            'points' => (int) LoyaltyEntry::query()->sum('points'),
            'ready' => LoyaltyEntry::query()->toBase()->fromSub(LoyaltyEntry::query()->toBase()->select('client_id')->groupBy('client_id')->havingRaw('sum(points) >= ?', [$this->settings->fewestPoints()]), 'ready')->count(),
            'earned' => $of(LoyaltyEntryType::Earned, 'points'),
            'earned_orders' => $of(LoyaltyEntryType::Earned, 'orders'),
            'used' => $of(LoyaltyEntryType::Used, 'points'),
            'used_orders' => $of(LoyaltyEntryType::Used, 'orders'),
        ];
    }
}
