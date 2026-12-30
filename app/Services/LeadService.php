<?php

namespace App\Services;

use App\Enums\ContactType;
use App\Enums\InquiryDecisionType;
use App\Enums\InquiryStatus;
use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Enums\Role;
use App\Events\MarketingWorkChanged;
use App\Exceptions\ActionBlocked;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\Conversation;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\LeadNote;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Opens, claims, qualifies and loses leads. */
class LeadService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly WorkNotifier $notifier,
        private readonly ConversationService $chats,
        private readonly InquiryService $inquiries,
    ) {}

    /**
     * The client's one lead. Opened unclaimed the first time they chat, send
     * an inquiry or book a visit, and Marketing is told.
     */
    public function openFor(Client $client, LeadSource $source): Lead
    {
        return DB::transaction(function () use ($client, $source): Lead {
            $lead = Lead::query()->createOrFirst(['client_id' => $client->id], ['source' => $source]);
            $client->setRelation('lead', $lead);

            if ($lead->wasRecentlyCreated) {
                $this->audit->record($client->user, 'lead.opened', $lead, ['status' => [null, LeadStatus::Unclaimed]]);
                $this->notifier->leadOpened($lead);
            }

            return $lead;
        });
    }

    /** The first to claim becomes the owner. Anyone after them is told who was first. */
    public function claim(Lead $lead, User $by): void
    {
        DB::transaction(function () use ($lead, $by): void {
            $claimed = Lead::query()->whereKey($lead->id)->unclaimed()
                ->update(['owner_id' => $by->id, 'claimed_at' => now()]);

            $lead->refresh();

            if ($claimed === 0) {
                throw new ActionBlocked($lead->isOwnedBy($by)
                    ? 'You already own this lead.'
                    : "{$lead->owner?->name} claimed {$lead->client->full_name} first.");
            }

            $this->audit->record($by, 'lead.claimed', $lead, [
                'status' => [LeadStatus::Unclaimed, LeadStatus::Claimed],
                'owner' => [null, $by->name],
            ]);

            $chat = Conversation::query()->firstWhere('client_id', $lead->client_id);

            if ($chat !== null) {
                $this->chats->addMember($chat, $by->id);
            }

            MarketingWorkChanged::dispatch();
        });
    }

    /**
     * The lead of a client already on file, whom the user is recording. A client
     * who only made an account has none yet, so theirs starts out as the user's.
     */
    public function takeOver(Client $client, User $by, LeadSource $source): Lead
    {
        return DB::transaction(function () use ($client, $by, $source): Lead {
            $lead = Lead::query()->createOrFirst(['client_id' => $client->id], [
                'owner_id' => $by->id,
                'source' => $source,
                'claimed_at' => now(),
            ]);
            $client->setRelation('lead', $lead);

            if ($lead->wasRecentlyCreated) {
                $this->audit->record($by, 'lead.claimed', $lead, [
                    'status' => [null, LeadStatus::Claimed],
                    'owner' => [null, $by->name],
                ]);
            } elseif ($lead->owner_id === null) {
                $this->claim($lead, $by);
            } elseif (! $lead->isOwnedBy($by)) {
                throw new ActionBlocked("{$lead->owner?->name} owns this lead. Ask them to record it.");
            }

            return $lead;
        });
    }

    /**
     * The client already on file with this phone or email, if there is one.
     * A client with an account is also found by the account's own phone and email.
     */
    public function onFile(?string $phone, ?string $email): ?Client
    {
        $phone = ClientContact::normalize(ContactType::Phone, (string) $phone);
        $email = ClientContact::normalize(ContactType::Email, (string) $email);

        if ($phone === '' && $email === '') {
            return null;
        }

        return Client::query()
            ->where(function ($query) use ($phone, $email): void {
                if ($phone !== '') {
                    $query->orWhereHas('contacts', fn ($contact) => $contact->where('type', ContactType::Phone)->where('value', $phone));
                }

                if ($email !== '') {
                    $query->orWhereHas('contacts', fn ($contact) => $contact->where('type', ContactType::Email)->where('value', $email))
                        ->orWhereHas('user', fn ($user) => $user->whereRaw('lower(email) = ?', [$email]));
                }
            })
            ->orderBy('id')
            ->first();
    }

    /**
     * A client who reached Regray outside the app. Whoever records them owns the lead.
     *
     * @param  array{full_name: string, company?: string|null, phone?: string|null, email?: string|null, source: string, notes?: string|null}  $data
     */
    public function recordClient(array $data, User $by): Client
    {
        return DB::transaction(function () use ($data, $by): Client {
            $client = Client::create([
                'full_name' => $data['full_name'],
                'company' => $data['company'] ?? null,
                'created_by' => $by->id,
            ]);

            foreach (ContactType::cases() as $type) {
                if (filled($data[$type->value] ?? null)) {
                    $client->contacts()->create([
                        'type' => $type,
                        'value' => ClientContact::normalize($type, (string) $data[$type->value]),
                    ]);
                }
            }

            $lead = $client->lead()->create([
                'owner_id' => $by->id,
                'source' => $data['source'],
                'claimed_at' => now(),
            ]);

            $client->setRelation('lead', $lead);
            $this->audit->record($by, 'client.recorded', $client, ['name' => [null, $client->full_name]]);
            $this->audit->record($by, 'lead.claimed', $lead, [
                'status' => [null, LeadStatus::Claimed],
                'owner' => [null, $by->name],
            ]);

            if (filled($data['notes'] ?? null)) {
                $this->addNote($lead, $by, (string) $data['notes']);
            }

            return $client;
        });
    }

    public function addNote(Lead $lead, User $by, string $body): LeadNote
    {
        return DB::transaction(function () use ($lead, $by, $body): LeadNote {
            $note = $lead->notes()->create(['user_id' => $by->id, 'body' => $body]);
            $this->audit->record($by, 'lead.note_added', $lead);

            return $note;
        });
    }

    /** Gives the inquiry its team and group chat, and moves it to Negotiation. */
    public function qualify(Inquiry $inquiry, User $by, User $sales, User $draftsman, ?string $note = null): void
    {
        DB::transaction(function () use ($inquiry, $by, $sales, $draftsman, $note): void {
            $inquiry = $this->undecided($inquiry);

            $inquiry->decision()->create([
                'decision' => InquiryDecisionType::Qualified,
                'decided_by' => $by->id,
                'decided_at' => now(),
            ]);

            foreach ([[Role::Sales, $sales], [Role::Draftsman, $draftsman]] as [$role, $user]) {
                $inquiry->staff()->create([
                    'user_id' => $user->id,
                    'role' => $role,
                    'assigned_by' => $by->id,
                    'assigned_at' => now(),
                ]);
            }

            if (filled($note)) {
                $inquiry->notes()->create(['user_id' => $by->id, 'body' => $note]);
            }

            $this->audit->record($by, 'lead.qualified', $inquiry, [
                'lead_status' => [LeadStatus::Claimed, LeadStatus::Qualified],
                'sales' => [null, $sales->name],
                'draftsman' => [null, $draftsman->name],
            ]);
            $this->inquiries->changeStatus($inquiry, InquiryStatus::Negotiation, $by);
            // Locked, so a lead that moves at the same time never leaves its old owner in the new chat.
            $owner = $inquiry->client->lead()->lockForUpdate()->with('owner')->first()?->owner;
            $this->chats->inquiryChat($inquiry, $owner ?? $by, $sales, $draftsman);
            $this->notifier->qualified($inquiry, $sales, $draftsman);
        });
    }

    /** The lead will not go ahead, so its inquiry is cancelled. A later inquiry is decided on its own. */
    public function markLost(Inquiry $inquiry, User $by, string $reason): void
    {
        DB::transaction(function () use ($inquiry, $by, $reason): void {
            $inquiry = $this->undecided($inquiry);

            $inquiry->decision()->create([
                'decision' => InquiryDecisionType::Lost,
                'reason' => $reason,
                'decided_by' => $by->id,
                'decided_at' => now(),
            ]);

            $this->audit->record($by, 'lead.lost', $inquiry, [
                'lead_status' => [LeadStatus::Claimed, LeadStatus::Lost],
            ], $reason);
            $this->inquiries->changeStatus($inquiry, InquiryStatus::Cancelled, $by, $reason);
            $this->notifier->inquiryCancelled($inquiry, $by);
        });
    }

    /** The inquiry, locked, so it is decided only once. */
    private function undecided(Inquiry $inquiry): Inquiry
    {
        $locked = Inquiry::query()->lockForUpdate()->with(['client.user', 'client.lead.owner', 'decision', 'projects'])->findOrFail($inquiry->id);

        if (! $locked->awaitsDecision()) {
            throw new ActionBlocked("{$locked->reference} is already decided.");
        }

        return $locked;
    }
}
