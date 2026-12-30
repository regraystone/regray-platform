<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Presenters\ClientPresenter;
use App\Http\Presenters\InquiryPresenter;
use App\Models\Client;
use App\Models\LoyaltyTier;
use App\Models\User;
use App\Queries\ClientList;
use App\Queries\LoyaltyClients;
use App\Queries\StaffPicker;
use App\Services\ClientLinks;
use App\Support\Paging;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Every client on file, with or without an account, and linking one to the account they made. */
class ClientController extends Controller
{
    public function index(Request $request, ClientList $clients, LoyaltyClients $loyalty, StaffPicker $staff): Response
    {
        $tab = $request->string('tab')->toString();
        $tab = in_array($tab, ClientList::TABS, true) ? $tab : ClientList::TABS[0];
        $search = trim($request->string('q')->toString());
        $sort = InquiryPresenter::sort($request->string('sort')->toString(), ClientList::SORTS);

        $matches = $clients->matches();
        $toLink = array_values($matches->keys()->all());
        $rows = $clients->page($tab, $search, $sort, $toLink);
        $points = $loyalty->query()->whereKey($rows->pluck('id')->all())->get()->keyBy('id');
        $tiers = LoyaltyTier::query()->pluck('name', 'id');

        return Inertia::render('admin/clients', [
            'filters' => ['q' => $search, 'tab' => $tab, 'sort' => $sort],
            'sorts' => InquiryPresenter::sorts(ClientList::SORTS),
            'counts' => $clients->counts($toLink),
            'paging' => Paging::present($rows),
            'clients' => $rows->getCollection()->map(fn (Client $client): array => [
                ...ClientPresenter::row($client, $matches->get($client->id), $request->user()),
                'points' => (int) $points->get($client->id)?->getAttribute('points'),
                'tier' => $tiers->get($points->get($client->id)?->getAttribute('tier_id')),
            ]),
            'owners' => $staff->marketing(),
        ]);
    }

    public function link(Request $request, Client $client, User $user, ClientLinks $links): RedirectResponse
    {
        $links->link($request->user(), $client, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} is linked to their account."]);

        return back(303);
    }

    public function separate(Request $request, Client $client, User $user, ClientLinks $links): RedirectResponse
    {
        $links->dismiss($request->user(), $client, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$client->full_name} and the new account stay separate."]);

        return back(303);
    }
}
