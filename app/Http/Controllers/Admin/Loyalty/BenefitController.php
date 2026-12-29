<?php

namespace App\Http\Controllers\Admin\Loyalty;

use App\Http\Controllers\Controller;
use App\Models\LoyaltyBenefit;
use App\Models\LoyaltyTier;
use App\Queries\ArchivedBy;
use App\Queries\LoyaltyClients;
use App\Services\Loyalty;
use App\Support\LocalTime;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** What members get, as the Rewards page lists it. */
class BenefitController extends Controller
{
    public function index(Request $request, LoyaltyClients $clients): Response
    {
        $tiers = LoyaltyTier::query()->current()->get();
        $search = trim($request->string('q')->toString());
        $tier = $tiers->find($request->integer('tier'))?->id;
        $status = $request->string('status')->toString();
        $status = in_array($status, ['active', 'hidden', 'archived'], true) ? $status : null;

        $rows = Paging::of(LoyaltyBenefit::query()->with('tier')
            ->when($search !== '', fn (Builder $query) => $query->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%'))
            ->when($tier !== null, fn (Builder $query) => $query->where('loyalty_tier_id', $tier))
            ->when($status === 'archived', fn (Builder $query) => $query->whereNotNull('archived_at'), fn (Builder $query) => $query->whereNull('archived_at'))
            ->when($status === 'active' || $status === 'hidden', fn (Builder $query) => $query->where('is_active', $status === 'active'))
            ->orderBy(LoyaltyTier::query()->select('lifetime_from')->whereColumn('loyalty_tiers.id', 'loyalty_benefits.loyalty_tier_id'))->orderBy('id'));
        $counts = $clients->perTier();
        $by = ArchivedBy::names(LoyaltyBenefit::class, $rows->getCollection());

        return Inertia::render('admin/loyalty/benefits', [
            'filters' => ['q' => $search, 'tier' => $tier === null ? null : (string) $tier, 'status' => $status],
            'tiers' => $tiers->map(fn (LoyaltyTier $tier): array => ['value' => (string) $tier->id, 'label' => $tier->name]),
            'paging' => Paging::present($rows),
            'benefits' => $rows->getCollection()->map(function (LoyaltyBenefit $benefit) use ($tiers, $counts, $by): array {
                $members = $tiers->filter(fn (LoyaltyTier $tier): bool => (float) $tier->lifetime_from >= (float) $benefit->tier->lifetime_from);

                return [
                    'id' => $benefit->id,
                    'name' => $benefit->name,
                    'tier_id' => (string) $benefit->loyalty_tier_id,
                    'tier' => $benefit->tier->name,
                    'active' => $benefit->is_active,
                    'members' => $members->pluck('name')->values(),
                    'clients' => $members->sum(fn (LoyaltyTier $tier): int => $counts->get($tier->id, 0)),
                    'archived' => $benefit->archived_at === null ? null : LocalTime::from($benefit->archived_at)->format('M j, Y'),
                    'archived_by' => $by->get($benefit->id),
                ];
            }),
        ]);
    }

    public function store(Request $request, Loyalty $loyalty): RedirectResponse
    {
        return $this->saved($loyalty->saveBenefit($request->user(), null, $this->data($request, null))->name.' added.');
    }

    public function update(Request $request, LoyaltyBenefit $benefit, Loyalty $loyalty): RedirectResponse
    {
        return $this->saved($loyalty->saveBenefit($request->user(), $benefit, $this->data($request, $benefit))->name.' saved.');
    }

    public function show(Request $request, LoyaltyBenefit $benefit, Loyalty $loyalty): RedirectResponse
    {
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $loyalty->showBenefit($request->user(), $benefit, $on);

        return $this->saved($on ? "{$benefit->name} is on the website." : "{$benefit->name} is hidden.");
    }

    public function archive(Request $request, LoyaltyBenefit $benefit, Loyalty $loyalty): RedirectResponse
    {
        $loyalty->archiveBenefit($request->user(), $benefit);

        return $this->saved("{$benefit->name} archived.");
    }

    public function restore(Request $request, LoyaltyBenefit $benefit, Loyalty $loyalty): RedirectResponse
    {
        $loyalty->restoreBenefit($request->user(), $benefit);

        return $this->saved("{$benefit->name} restored. It is hidden until you show it.");
    }

    /** @return array{name: string, loyalty_tier_id: int} */
    private function data(Request $request, ?LoyaltyBenefit $benefit): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique(LoyaltyBenefit::class, 'name')->ignore($benefit)],
            'tier' => ['required', 'integer', Rule::exists(LoyaltyTier::class, 'id')->whereNull('archived_at')],
        ], ['name.unique' => 'There is a benefit with this name already, maybe an archived one.']);

        return ['name' => trim($data['name']), 'loyalty_tier_id' => (int) $data['tier']];
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back(303);
    }
}
