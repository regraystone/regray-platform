<?php

namespace App\Services;

use App\Enums\ContactType;
use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Exceptions\ActionBlocked;
use App\Models\Client;
use App\Models\Conversation;
use App\Models\Inquiry;
use App\Models\User;
use App\Notifications\WorkNotice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * A client Marketing recorded without an account who later registers with the
 * same verified email or the same phone. The Administrator links the record
 * to the new account, or says it is not the same person.
 */
class ClientLinks
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ConversationService $chats,
    ) {}

    /**
     * Each record with no account and the new account it matches, the newest
     * account first.
     *
     * @return Collection<int, array{record: Client, account: Client, by: non-empty-list<string>}>
     */
    public function waiting(): Collection
    {
        $records = Client::query()->whereNull('user_id')
            ->whereHas('contacts')
            ->with(['contacts', 'lead.owner', 'inquiries'])
            ->get();

        if ($records->isEmpty()) {
            return new Collection;
        }

        $dismissed = DB::table('client_link_dismissals')->get()->map(fn (object $row): string => "{$row->client_id}:{$row->user_id}")->all();
        $phones = $records->flatMap(fn (Client $record) => $record->contacts->where('type', ContactType::Phone)->pluck('value'))->unique()->values()->all();
        $emails = $records->flatMap(fn (Client $record) => $record->contacts->where('type', ContactType::Email)->pluck('value'))->unique()->values()->all();

        $accounts = Client::query()->whereNotNull('user_id')
            ->where(fn (Builder $any) => $any
                ->whereHas('contacts', fn (Builder $contact) => $contact->where('type', ContactType::Phone)->whereIn('value', $phones))
                ->orWhereHas('user', fn (Builder $user) => $user->whereNotNull('email_verified_at')->whereIn(DB::raw('lower(email)'), $emails)))
            ->with(['user', 'contacts'])
            ->get();

        $matches = [];

        foreach ($accounts->sortByDesc('user_id') as $account) {
            foreach ($records as $record) {
                $by = $account->user === null ? [] : $this->matchedBy($record, $account->user, $account);

                if ($by !== [] && ! in_array("{$record->id}:{$account->user_id}", $dismissed, true)) {
                    $matches[] = ['record' => $record, 'account' => $account, 'by' => $by];
                }
            }
        }

        return new Collection($matches);
    }

    /**
     * What the record and the account share: the phone, the verified email, or both.
     *
     * @return list<string>
     */
    private function matchedBy(Client $record, User $user, Client $account): array
    {
        $phone = $record->contact(ContactType::Phone);
        $email = $record->contact(ContactType::Email);
        $by = [];

        if ($phone !== null && $account->contact(ContactType::Phone) === $phone) {
            $by[] = 'phone';
        }

        if ($email !== null && $user->email_verified_at !== null && strtolower($user->email) === $email) {
            $by[] = 'email';
        }

        return $by;
    }

    /** Tells the Administrator when a new account matches a client already on file. */
    public function noticeAccount(User $user): void
    {
        $match = $this->waiting()->first(fn (array $match): bool => $match['account']->user_id === $user->id);

        if ($match !== null) {
            // Asked by name, so a system with no Administrator yet still registers clients.
            $admins = User::query()->active()->whereHas('roles', fn (Builder $role) => $role->where('name', Role::Administrator->value))->get();
            Notification::send($admins, new WorkNotice(
                'client.on_file',
                "{$user->name} may already be on file",
                'Their new account has the same '.implode(' and ', $match['by'])." as the record of {$match['record']->full_name}. Link them, or say they are not the same person.",
                route('admin.clients', ['tab' => 'link'], absolute: false),
                "client:{$match['record']->id}",
            ));
        }
    }

    /**
     * The record, with its lead, inquiries and history, becomes the account's
     * client. The empty client made when they registered goes.
     */
    public function link(User $by, Client $record, User $user): void
    {
        DB::transaction(function () use ($by, $record, $user): void {
            $record = Client::query()->whereKey($record->id)->lockForUpdate()->with('contacts')->firstOrFail();
            $made = Client::query()->where('user_id', $user->id)->lockForUpdate()->with('contacts')->first();

            if ($record->user_id !== null) {
                throw new ActionBlocked("{$record->full_name} is already linked to an account.");
            }

            if ($made === null || $this->matchedBy($record, $user, $made) === []) {
                throw new ActionBlocked("{$record->full_name} and this account no longer have the same phone or verified email.");
            }

            if ($made->lead()->exists() || $made->inquiries()->exists() || $made->teamChat()->exists()) {
                throw new ActionBlocked("{$user->name} has already started their own chat or inquiry, so the two records cannot be joined here.");
            }

            if ($made->loyaltyEntries()->exists() && $record->loyaltyEntries()->exists()) {
                throw new ActionBlocked("{$record->full_name} and this account both have points already, so the two records cannot be joined here.");
            }

            // Locked before they are read, so a lead or a team that changes at the same time never leaves the old person in a new chat.
            $record->inquiries()->orderBy('id')->lockForUpdate()->get(['id']);
            $record->lead()->lockForUpdate()->first(['id']);
            $record->load(['inquiries.staff.user', 'inquiries.conversation', 'lead.owner']);

            $contacts = $made->contacts;
            $made->loyaltyEntries()->update(['client_id' => $record->id]);
            $made->delete();

            $record->update(['user_id' => $user->id, 'full_name' => $user->name]);

            foreach ($contacts as $contact) {
                $record->contacts()->firstOrCreate(['type' => $contact->type, 'value' => $contact->value]);
            }

            // With an account, the client now has the group chat of each inquiry under way.
            foreach ($record->inquiries as $inquiry) {
                if (self::opensChat($record, $inquiry)) {
                    $inquiry->setRelation('client', $record);
                    $this->chats->inquiryChat($inquiry, $record->lead->owner, $inquiry->assigned(Role::Sales), $inquiry->assigned(Role::Draftsman));
                }
            }

            $team = Conversation::query()->firstWhere('client_id', $record->id);

            if ($team !== null) {
                $this->chats->addMember($team, $user->id);
            }

            $this->audit->record($by, 'client.linked', $record, ['account' => [null, $user->email]]);
            $record->lead?->owner?->notify(new WorkNotice(
                'client.linked',
                "{$record->full_name} has an account now",
                "{$by->name} linked your lead to the account they made.",
                route('marketing.leads', absolute: false),
                "client:{$record->id}",
            ));
        });
    }

    /** Whether linking the record opens the group chat of this inquiry of theirs. */
    public static function opensChat(Client $record, Inquiry $inquiry): bool
    {
        return $inquiry->conversation === null
            && $record->lead?->owner !== null
            && $inquiry->assigned(Role::Sales) !== null
            && $inquiry->assigned(Role::Draftsman) !== null
            && in_array($inquiry->status, InquiryStatus::open(), true);
    }

    public function dismiss(User $by, Client $record, User $user): void
    {
        DB::transaction(function () use ($by, $record, $user): void {
            $made = Client::query()->where('user_id', $user->id)->with('contacts')->first();

            if ($record->user_id !== null || $made === null || $this->matchedBy($record, $user, $made) === []) {
                throw new ActionBlocked("{$record->full_name} and this account do not match any more.");
            }

            $isNew = DB::table('client_link_dismissals')->insertOrIgnore([
                'client_id' => $record->id,
                'user_id' => $user->id,
                'dismissed_by' => $by->id,
                'created_at' => now(),
            ]);

            if ($isNew > 0) {
                $this->audit->record($by, 'client.link_dismissed', $record, ['account' => [$user->email, null]]);
            }
        });
    }
}
