<?php

namespace App\Http\Controllers\Admin\Loyalty;

use App\Http\Controllers\Controller;
use App\Http\Presenters\LoyaltyPresenter;
use App\Models\LoyaltyBenefit;
use App\Models\LoyaltyTier;
use App\Queries\ArchivedBy;
use App\Queries\LoyaltyClients;
use App\Services\Loyalty;
use App\Support\LocalTime;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The membership tiers, and what each earns back. */
class TierController extends Controller
{
    public function index(Request $request, LoyaltyClients $clients, Settings $settings): Response
    {
        $search = trim($request->string('q')->toString());
        $isArchived = $request->query('status') === 'archived';
        $current = LoyaltyTier::query()->current()->with(['benefits' => fn ($benefits) => $benefits->whereNull('archived_at')->where('is_active', true)->orderBy('id')])->get();
        $tiers = $isArchived ? LoyaltyTier::query()->whereNotNull('archived_at')->latest('archived_at')->get() : $current;
        $counts = $clients->perTier();
        $by = ArchivedBy::names(LoyaltyTier::class, $tiers);

        return Inertia::render('admin/loyalty/tiers', [
            'filters' => ['q' => $search, 'status' => $isArchived ? 'archived' : ($request->query('status') === 'current' ? 'current' : null)],
            'rules' => LoyaltyPresenter::rules($settings),
            // A handful at most, so there are no pages.
            'tiers' => $tiers->filter(fn (LoyaltyTier $tier): bool => $search === '' || mb_stripos($tier->name, $search) !== false)
                ->map(function (LoyaltyTier $tier) use ($current, $counts, $by): array {
                    $place = $current->search(fn (LoyaltyTier $one): bool => $one->id === $tier->id);
                    $next = $place === false ? null : $current->get($place + 1);
                    $below = $place === false || $place === 0 ? null : $current->get($place - 1);

                    return [
                        'id' => $tier->id,
                        'name' => $tier->name,
                        'from' => (float) $tier->lifetime_from,
                        'rate' => LoyaltyPresenter::rate($tier->rate),
                        'clients' => $counts->get($tier->id, 0),
                        'is_first' => $tier->isFirst(),
                        'next' => $next === null ? null : ['name' => $next->name, 'from' => (float) $next->lifetime_from],
                        'below' => $below === null ? null : ['name' => $below->name, 'rate' => LoyaltyPresenter::rate($below->rate)],
                        'benefits' => $place === false ? [] : $tier->benefits->map(fn (LoyaltyBenefit $benefit): string => $benefit->name)->values(),
                        'archived' => $tier->archived_at === null ? null : LocalTime::from($tier->archived_at)->format('M j, Y'),
                        'archived_by' => $by->get($tier->id),
                    ];
                })->values(),
        ]);
    }

    public function store(Request $request, Loyalty $loyalty): RedirectResponse
    {
        return $this->saved($loyalty->saveTier($request->user(), null, $this->data($request, null))->name.' added.');
    }

    public function update(Request $request, LoyaltyTier $tier, Loyalty $loyalty): RedirectResponse
    {
        return $this->saved($loyalty->saveTier($request->user(), $tier, $this->data($request, $tier))->name.' saved.');
    }

    public function archive(Request $request, LoyaltyTier $tier, Loyalty $loyalty): RedirectResponse
    {
        $loyalty->archiveTier($request->user(), $tier);

        return $this->saved("{$tier->name} archived.");
    }

    public function restore(Request $request, LoyaltyTier $tier, Loyalty $loyalty): RedirectResponse
    {
        $loyalty->restoreTier($request->user(), $tier);

        return $this->saved("{$tier->name} restored.");
    }

    /** @return array{name: string, lifetime_from: string, rate: string} */
    private function data(Request $request, ?LoyaltyTier $tier): array
    {
        $isFirst = $tier?->isFirst() ?? false;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique(LoyaltyTier::class, 'name')->ignore($tier)],
            'lifetime_from' => ['required', 'numeric', 'decimal:0,2', $isFirst ? 'in:0' : 'gt:0', 'max:999999999',
                ...($isFirst ? [] : [Rule::unique(LoyaltyTier::class, 'lifetime_from')->ignore($tier)->whereNull('archived_at')])],
            'rate' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:100'],
        ], [
            'name.unique' => 'There is a tier with this name already, maybe an archived one.',
            'lifetime_from.unique' => 'Another tier starts at this amount. Each tier needs its own.',
            'lifetime_from.gt' => 'Enter more than ₱0. Every client starts in the first tier.',
            'lifetime_from.in' => 'Every client starts in this tier, so it stays at ₱0.',
        ], ['lifetime_from' => 'amount', 'rate' => 'percent']);

        return ['name' => trim($data['name']), 'lifetime_from' => (string) $data['lifetime_from'], 'rate' => (string) $data['rate']];
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back(303);
    }
}
