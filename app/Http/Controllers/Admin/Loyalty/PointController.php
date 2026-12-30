<?php

namespace App\Http\Controllers\Admin\Loyalty;

use App\Enums\ContactType;
use App\Enums\LoyaltyEntryType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\LoyaltyPresenter;
use App\Models\Client;
use App\Models\LoyaltyEntry;
use App\Models\LoyaltyTier;
use App\Queries\LoyaltyClients;
use App\Services\Loyalty;
use App\Support\Money;
use App\Support\Paging;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** What each client has earned and not used yet. */
class PointController extends Controller
{
    /** How many of the latest changes a client's window shows. */
    private const int LATEST = 3;

    public function index(Request $request, LoyaltyClients $clients, Settings $settings): Response
    {
        $tiers = LoyaltyTier::query()->current()->get();
        $search = trim($request->string('q')->toString());
        $tier = $tiers->find($request->integer('tier'))?->id;
        $sort = InquiryPresenter::sort($request->string('sort')->toString(), LoyaltyClients::SORTS);
        $rows = $clients->page($search, $tier, $sort);
        $rows->getCollection()->load(['loyaltyEntries' => fn ($entries) => $entries->with('inquiry')->latest('id')->limit(self::LATEST)]);
        $opened = LoyaltyEntry::query()->whereIn('client_id', $rows->getCollection()->modelKeys())->where('type', LoyaltyEntryType::Opening)->pluck('client_id');
        $figures = $clients->figures();

        return Inertia::render('admin/loyalty/points', [
            'filters' => ['q' => $search, 'tier' => $tier === null ? null : (string) $tier, 'sort' => $sort === array_key_first(LoyaltyClients::SORTS) ? null : $sort],
            'tiers' => $tiers->map(fn (LoyaltyTier $tier): array => ['value' => (string) $tier->id, 'label' => $tier->name]),
            'figures' => [...$figures, 'worth' => Money::pesos($figures['points'] * $settings->pointValue())],
            'rules' => LoyaltyPresenter::rules($settings),
            'paging' => Paging::present($rows),
            'clients' => $rows->getCollection()->map(function (Client $client) use ($tiers, $settings, $opened): array {
                $lifetime = (float) $client->getAttribute('lifetime');
                $points = (int) $client->getAttribute('points');
                $next = $tiers->first(fn (LoyaltyTier $tier): bool => (float) $tier->lifetime_from > $lifetime);

                return [
                    'id' => $client->id,
                    'name' => $client->full_name,
                    'contact' => $client->contact(ContactType::Phone) ?? $client->user->email ?? $client->contact(ContactType::Email),
                    'tier' => $tiers->firstWhere('id', $client->getAttribute('tier_id'))?->name,
                    'lifetime' => Money::pesos($lifetime),
                    'next' => $next === null ? null : ['name' => $next->name, 'more' => Money::pesos((float) $next->lifetime_from - $lifetime)],
                    'points' => $points,
                    'worth' => Money::pesos($points * $settings->pointValue()),
                    'status' => match (true) {
                        $points >= $settings->fewestPoints() => 'ready',
                        $points > 0 => 'adding',
                        default => 'none',
                    },
                    'can_open' => ! $opened->contains($client->id),
                    'latest' => $client->loyaltyEntries->map(LoyaltyPresenter::entry(...))->values(),
                ];
            }),
        ]);
    }

    public function open(Request $request, Client $client, Loyalty $loyalty): RedirectResponse
    {
        $data = $request->validate([
            'points' => ['required', 'integer', 'min:1', 'max:100000000'],
            'reason' => ['required', 'string', 'max:500'],
        ], ['points.min' => 'Enter 1 point or more.', 'reason.required' => 'Say where these points come from.']);

        $loyalty->openingPoints($request->user(), $client, (int) $data['points'], $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Opening points of {$client->full_name} saved."]);

        return back(303);
    }

    public function removeOpening(Request $request, Client $client, Loyalty $loyalty): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say what is wrong with these points.']);

        $loyalty->removeOpeningPoints($request->user(), $client, $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Opening points of {$client->full_name} removed."]);

        return back(303);
    }
}
