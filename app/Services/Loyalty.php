<?php

namespace App\Services;

use App\Enums\LoyaltyEntryType;
use App\Exceptions\ActionBlocked;
use App\Http\Presenters\LoyaltyPresenter;
use App\Models\Client;
use App\Models\LoyaltyBenefit;
use App\Models\LoyaltyEntry;
use App\Models\LoyaltyTier;
use App\Models\Setting;
use App\Models\User;
use App\Services\Catalog\CatalogAudit;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What the Administrator changes about points, tiers and benefits. */
class Loyalty
{
    public function __construct(
        private readonly CatalogAudit $catalog,
        private readonly AuditLogger $audit,
        private readonly Settings $settings,
    ) {}

    /** @param  array{name: string, lifetime_from: string, rate: string}  $data */
    public function saveTier(User $by, ?LoyaltyTier $tier, array $data): LoyaltyTier
    {
        return DB::transaction(function () use ($by, $tier, $data): LoyaltyTier {
            $this->lockTiers();

            if ($tier === null) {
                $this->checkAmount($data['lifetime_from'], null);
                $this->checkRate($data, null);
                $tier = LoyaltyTier::query()->create($data)->refresh();
                $this->catalog->created($by, $tier, $tier->only(['name', 'lifetime_from', 'rate']));

                return $tier;
            }

            $tier = $this->current(LoyaltyTier::query(), $tier->id);

            // Every client starts in the first tier, so it stays at 0.
            if ($tier->isFirst()) {
                $data['lifetime_from'] = '0';
            } else {
                $this->checkAmount($data['lifetime_from'], $tier);
            }

            $this->checkRate($data, $tier);

            $before = $tier->only(['name', 'lifetime_from', 'rate']);
            $tier->update($data);
            $this->catalog->updated($by, $tier, $before, $tier->refresh()->only(['name', 'lifetime_from', 'rate']));

            return $tier;
        });
    }

    public function archiveTier(User $by, LoyaltyTier $tier): void
    {
        DB::transaction(function () use ($by, $tier): void {
            $this->lockTiers();
            $tier = $this->current(LoyaltyTier::query(), $tier->id);

            if ($tier->isFirst()) {
                throw new ActionBlocked("{$tier->name} cannot be archived. Every client starts in it.");
            }

            $benefits = $tier->benefits()->whereNull('archived_at')->count();

            if ($benefits > 0) {
                throw new ActionBlocked($benefits === 1
                    ? "{$tier->name} cannot be archived yet: a benefit starts from it. Give that benefit another tier first."
                    : "{$tier->name} cannot be archived yet: {$benefits} benefits start from it. Give them another tier first.");
            }

            $tier->update(['archived_at' => now()]);
            $this->catalog->archived($by, $tier, $tier->name);
        });
    }

    public function restoreTier(User $by, LoyaltyTier $tier): void
    {
        DB::transaction(function () use ($by, $tier): void {
            $this->lockTiers();
            $tier = $this->archived(LoyaltyTier::query(), $tier->id);
            $this->checkAmount($tier->lifetime_from, $tier);

            if (($wrong = $this->rateOutOfOrder($tier->lifetime_from, $tier->rate, $tier)) !== null) {
                throw new ActionBlocked("{$tier->name} cannot be restored. {$wrong}");
            }

            $tier->update(['archived_at' => null]);
            $this->catalog->restored($by, $tier, $tier->name);
        });
    }

    /** @param  array{name: string, loyalty_tier_id: int}  $data */
    public function saveBenefit(User $by, ?LoyaltyBenefit $benefit, array $data): LoyaltyBenefit
    {
        return DB::transaction(function () use ($by, $benefit, $data): LoyaltyBenefit {
            $this->lockTiers();
            $this->current(LoyaltyTier::query(), $data['loyalty_tier_id']);
            $values = fn (LoyaltyBenefit $item): array => ['name' => $item->name, 'from_tier' => $item->tier()->value('name')];

            if ($benefit === null) {
                $benefit = LoyaltyBenefit::query()->create($data)->refresh();
                $this->catalog->created($by, $benefit, $values($benefit));

                return $benefit;
            }

            $benefit = $this->current(LoyaltyBenefit::query(), $benefit->id);
            $before = $values($benefit);
            $benefit->update($data);
            $this->catalog->updated($by, $benefit, $before, $values($benefit));

            return $benefit;
        });
    }

    public function showBenefit(User $by, LoyaltyBenefit $benefit, bool $on): void
    {
        DB::transaction(function () use ($by, $benefit, $on): void {
            $benefit = $this->current(LoyaltyBenefit::query(), $benefit->id);

            if ($benefit->is_active !== $on) {
                $benefit->update(['is_active' => $on]);
                $this->catalog->switched($by, $benefit, $on, $benefit->name);
            }
        });
    }

    public function archiveBenefit(User $by, LoyaltyBenefit $benefit): void
    {
        DB::transaction(function () use ($by, $benefit): void {
            $benefit = $this->current(LoyaltyBenefit::query(), $benefit->id);
            $benefit->update(['archived_at' => now()]);
            $this->catalog->archived($by, $benefit, $benefit->name);
        });
    }

    /** It comes back hidden. */
    public function restoreBenefit(User $by, LoyaltyBenefit $benefit): void
    {
        DB::transaction(function () use ($by, $benefit): void {
            $this->lockTiers();
            $benefit = $this->archived(LoyaltyBenefit::query(), $benefit->id);

            if ($benefit->tier->archived_at !== null) {
                throw new ActionBlocked("Restore the tier {$benefit->tier->name} first. This benefit starts from it.");
            }

            $benefit->update(['archived_at' => null, 'is_active' => false]);
            $this->catalog->restored($by, $benefit, $benefit->name);
        });
    }

    /** The points a client had left in Regray, entered once. */
    public function openingPoints(User $by, Client $client, int $points, string $reason): void
    {
        DB::transaction(function () use ($by, $client, $points, $reason): void {
            Client::query()->lockForUpdate()->findOrFail($client->id);

            if ($client->loyaltyEntries()->where('type', LoyaltyEntryType::Opening)->exists()) {
                throw new ActionBlocked("The opening points of {$client->full_name} are entered already.");
            }

            LoyaltyEntry::query()->create([
                'client_id' => $client->id, 'type' => LoyaltyEntryType::Opening, 'points' => $points, 'point_value' => $this->settings->pointValue(),
            ]);
            $this->audit->record($by, 'points.opened', $client, ['points' => [null, $points]], $reason);
        });
    }

    /** Takes back a wrong entry, so the right number can be entered. Only while no other points build on it. */
    public function removeOpeningPoints(User $by, Client $client, string $reason): void
    {
        DB::transaction(function () use ($by, $client, $reason): void {
            Client::query()->lockForUpdate()->findOrFail($client->id);
            $entries = $client->loyaltyEntries()->get();
            $opening = $entries->firstWhere('type', LoyaltyEntryType::Opening)
                ?? throw new ActionBlocked("{$client->full_name} has no opening points any more.");

            if ($entries->count() > 1) {
                throw new ActionBlocked("The opening points of {$client->full_name} cannot be removed. Their points have changed since.");
            }

            $opening->delete();
            $this->audit->record($by, 'points.opening_removed', $client, ['points' => [$opening->points, null]], $reason);
        });
    }

    /** Whether something changed. */
    public function saveRules(User $by, float $value, int $minimum): bool
    {
        return DB::transaction(function () use ($by, $value, $minimum): bool {
            $before = ['points.value' => $this->settings->pointValue(), 'points.minimum' => $this->settings->fewestPoints()];
            $changes = array_filter(
                ['points.value' => [$before['points.value'], $value], 'points.minimum' => [$before['points.minimum'], $minimum]],
                fn (array $pair): bool => (float) $pair[0] !== (float) $pair[1],
            );

            if ($changes === []) {
                return false;
            }

            $this->settings->save(array_map(fn (array $pair): float|int => $pair[1], $changes));
            $this->audit->record($by, 'settings.changed', Setting::query()->where('name', array_key_first($changes))->firstOrFail(), $changes);

            return true;
        });
    }

    /** So two people cannot give two tiers the same amount, or a benefit a tier that is being archived. */
    private function lockTiers(): void
    {
        LoyaltyTier::query()->orderBy('id')->lockForUpdate()->get(['id']);
    }

    private function checkAmount(string $from, ?LoyaltyTier $except): void
    {
        $same = LoyaltyTier::query()->current()->where('lifetime_from', $from)->whereKeyNot($except?->id)->first();

        if ($same !== null) {
            throw new ActionBlocked("{$same->name} already starts at ".Money::pesos($from).'. Each tier needs its own amount.');
        }
    }

    /** @param  array{name: string, lifetime_from: string, rate: string}  $data */
    private function checkRate(array $data, ?LoyaltyTier $except): void
    {
        $wrong = $this->rateOutOfOrder($data['lifetime_from'], $data['rate'], $except);

        if ($wrong !== null) {
            throw ValidationException::withMessages(['rate' => $wrong]);
        }
    }

    /** A tier never earns back more than a higher one. The same is fine. */
    private function rateOutOfOrder(string $from, string $rate, ?LoyaltyTier $except): ?string
    {
        $others = LoyaltyTier::query()->current()->whereKeyNot($except?->id)->get();
        $lower = $others->filter(fn (LoyaltyTier $tier): bool => (float) $tier->lifetime_from < (float) $from)->sortByDesc('rate')->first();
        $higher = $others->filter(fn (LoyaltyTier $tier): bool => (float) $tier->lifetime_from > (float) $from)->sortBy('rate')->first();

        return match (true) {
            $higher !== null && (float) $rate > (float) $higher->rate => "{$higher->name} is a higher tier and earns back ".LoyaltyPresenter::rate($higher->rate).'%, so this tier cannot earn more than that.',
            $lower !== null && (float) $rate < (float) $lower->rate => "{$lower->name} is a lower tier and earns back ".LoyaltyPresenter::rate($lower->rate).'%, so this tier cannot earn less than that.',
            default => null,
        };
    }

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @return T
     */
    private function current(Builder $query, int $id): Model
    {
        return $query->whereNull('archived_at')->lockForUpdate()->find($id) ?? throw new ActionBlocked('It was archived in the meantime.');
    }

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @return T
     */
    private function archived(Builder $query, int $id): Model
    {
        return $query->whereNotNull('archived_at')->lockForUpdate()->find($id) ?? throw new ActionBlocked('It is not archived any more.');
    }
}
