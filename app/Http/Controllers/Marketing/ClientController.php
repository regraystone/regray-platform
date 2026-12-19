<?php

namespace App\Http\Controllers\Marketing;

use App\Enums\LeadSource;
use App\Exceptions\ActionBlocked;
use App\Http\Controllers\Controller;
use App\Http\Requests\Marketing\StoreClientRequest;
use App\Models\Client;
use App\Models\User;
use App\Services\LeadService;
use App\Support\LocalTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Records clients who reached Regray outside the app. */
class ClientController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('marketing/record-client', [
            'sources' => LeadSource::options(LeadSource::outside()),
            'next' => $this->next($request),
        ]);
    }

    /** Whether the phone or email typed so far belongs to a client already on file. */
    public function onFile(Request $request, LeadService $leads): JsonResponse
    {
        $client = $leads->onFile($request->string('phone')->toString(), $request->string('email')->toString());

        return response()->json(['match' => $client === null ? null : $this->match($client, $request->user())]);
    }

    public function store(StoreClientRequest $request, LeadService $leads): RedirectResponse
    {
        $client = $leads->recordClient($request->client(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$client->full_name} is saved, and is your lead."]);

        return $this->continue($request, $client);
    }

    /** Carries on with the record already on file, claiming it when nobody has. */
    public function useExisting(Request $request, Client $client, LeadService $leads): RedirectResponse
    {
        $user = $request->user();
        $lead = $client->lead ?? $leads->openFor($client, LeadSource::WalkIn);

        if ($lead->owner_id === null) {
            $leads->claim($lead, $user);
        } elseif (! $lead->isOwnedBy($user)) {
            throw new ActionBlocked("{$lead->owner?->name} owns this lead. Ask them to record it.");
        }

        return $this->continue($request, $client);
    }

    /** @return array<string, mixed> */
    private function match(Client $client, User $user): array
    {
        $lead = $client->lead;

        return [
            'id' => $client->id,
            'name' => $client->full_name,
            'account' => $client->user?->created_at === null
                ? 'a client with no account'
                : 'a client with an account since '.LocalTime::shortDay($client->user->created_at),
            'owner' => match (true) {
                $lead === null, $lead->owner_id === null => 'none',
                $lead->isOwnedBy($user) => 'you',
                default => 'other',
            },
            'owner_name' => $lead?->owner?->name,
        ];
    }

    private function next(Request $request): string
    {
        return $request->input('next') === 'visit' ? 'visit' : 'inquiry';
    }

    private function continue(Request $request, Client $client): RedirectResponse
    {
        return $this->next($request) === 'visit'
            ? to_route('marketing.visits.create', ['client' => $client->id])
            : to_route('marketing.inquiries.create', ['client' => $client->id]);
    }
}
