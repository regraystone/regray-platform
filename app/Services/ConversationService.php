<?php

namespace App\Services;

use App\Enums\ConversationType;
use App\Enums\LeadSource;
use App\Events\ConversationUpdated;
use App\Jobs\EmailUnreadChat;
use App\Models\Client;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\Inquiry;
use App\Models\Message;
use App\Models\User;
use App\Support\BusinessHours;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Opens chats, posts in them and keeps who read what. */
class ConversationService
{
    /** The words of the away message, as Regray has them. */
    public const string AWAY = "Thank you for reaching out to Regray Design Group. Our team will get back to you during our business hours, every day from 10:00 AM to 6:00 PM.\n\nThis is an automatic reply.";

    public function __construct(
        private readonly PrivateFiles $files,
        private readonly AuditLogger $audit,
    ) {}

    /** The client's chat with the Regray team, opened on first use. The lead owner is in it. */
    public function teamChat(Client $client): Conversation
    {
        $conversation = Conversation::query()->createOrFirst(
            ['client_id' => $client->id],
            ['type' => ConversationType::Team],
        );

        $this->addMember($conversation, $client->user_id);
        $this->addMember($conversation, $client->lead?->owner_id);

        return $conversation;
    }

    /** The group chat of a qualified inquiry. Only for a client with an account. */
    public function inquiryChat(Inquiry $inquiry, User $leadOwner, User $sales, User $draftsman): ?Conversation
    {
        if ($inquiry->client->user_id === null) {
            return null;
        }

        $conversation = Conversation::query()->createOrFirst(
            ['inquiry_id' => $inquiry->id],
            ['type' => ConversationType::Inquiry],
        );

        $this->addMember($conversation, $inquiry->client->user_id);
        $this->addMember($conversation, $sales->id);
        $this->addMember($conversation, $draftsman->id);
        $this->addMember($conversation, $leadOwner->id, ConversationMember::READER);

        $this->post($conversation, "Welcome to the chat for {$inquiry->title()}. {$sales->name} is your sales person and {$draftsman->name} is your draftsman.");

        return $conversation;
    }

    /** The direct chat of two staff members, opened on first use. */
    public function staffChat(User $one, User $other): Conversation
    {
        return DB::transaction(function () use ($one, $other): Conversation {
            // One at a time for the same person, so two clicks never open two chats.
            User::query()->whereKey(min($one->id, $other->id))->lockForUpdate()->first();

            $existing = Conversation::query()
                ->where('type', ConversationType::Staff)
                ->whereHas('members', fn ($member) => $member->where('user_id', $one->id))
                ->whereHas('members', fn ($member) => $member->where('user_id', $other->id))
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $conversation = Conversation::create(['type' => ConversationType::Staff]);
            $this->addMember($conversation, $one->id);
            $this->addMember($conversation, $other->id);

            return $conversation;
        });
    }

    /** @param  list<UploadedFile>  $files */
    public function send(Conversation $conversation, User $sender, ?string $body, array $files = [], ?int $replyTo = null): Message
    {
        $message = DB::transaction(function () use ($conversation, $sender, $body, $files, $replyTo): Message {
            $message = $conversation->messages()->create([
                'sender_id' => $sender->id,
                'type' => Message::TEXT,
                'body' => $body,
                'reply_to_id' => $replyTo,
            ]);

            foreach ($files as $file) {
                $message->files()->attach($this->files->store($file, 'chats', $sender));
            }

            $this->emailWhoHasNotRead($conversation, $message);

            $conversation->members()->where('user_id', $sender->id)->update(['last_read_message_id' => $message->id]);
            $conversation->touch();

            ConversationUpdated::dispatch($conversation);

            return $message;
        });

        $this->replyIfAway($conversation, $sender, $message);

        // A client's first message opens their lead, for any Marketing user to claim.
        if ($conversation->type === ConversationType::Team && $conversation->client?->user_id === $sender->id) {
            app(LeadService::class)->openFor($conversation->client, LeadSource::Chat);
        }

        return $message;
    }

    /**
     * The automatic reply to a client who writes outside business hours, in
     * the team chat or a group chat, once for each closed stretch. It has no
     * sender, so it is unread for nobody and sends no email. The chat's row is
     * locked while checking, so two messages sent at once get one reply.
     */
    public function replyIfAway(Conversation $conversation, User $sender, Message $message): ?Message
    {
        if (! config('messaging.away_reply') || $conversation->type === ConversationType::Staff || $sender->isStaff() || BusinessHours::isOpen($message->created_at)) {
            return null;
        }

        $since = BusinessHours::closedSince($message->created_at);
        $reply = DB::transaction(function () use ($conversation, $since): ?Message {
            Conversation::query()->whereKey($conversation->id)->lockForUpdate()->first();

            if ($conversation->messages()->where('type', Message::AWAY)->where('created_at', '>=', $since->utc())->exists()) {
                return null;
            }

            return $conversation->messages()->create(['type' => Message::AWAY, 'body' => self::AWAY]);
        });

        if ($reply !== null) {
            ConversationUpdated::dispatch($conversation);
        }

        return $reply;
    }

    /** A message from the system itself. */
    public function post(Conversation $conversation, string $body): Message
    {
        $message = $conversation->messages()->create(['type' => Message::SYSTEM, 'body' => $body]);
        ConversationUpdated::dispatch($conversation);

        return $message;
    }

    /** A card the system posts, showing a quotation, a site visit or a schedule as it is now. The text is for the list of chats. */
    public function postCard(Conversation $conversation, string $body, Model $subject): Message
    {
        $message = $conversation->messages()->create(['type' => Message::CARD, 'body' => $body]);
        $message->card()->create(['subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey()]);
        ConversationUpdated::dispatch($conversation);

        return $message;
    }

    /** The log keeps what the message said before. */
    public function edit(Message $message, User $by, string $body): void
    {
        if ($message->body === $body) {
            return;
        }

        DB::transaction(function () use ($message, $by, $body): void {
            $this->audit->record($by, 'chat.message_edited', $message->conversation, ['message' => [$message->body, $body]]);
            $message->update(['body' => $body, 'edited_at' => now()]);
            ConversationUpdated::dispatch($message->conversation);
        });
    }

    /** Hides the message from the chat. The log keeps the record. */
    public function delete(Message $message, User $by): void
    {
        DB::transaction(function () use ($message, $by): void {
            $this->audit->record($by, 'chat.message_deleted', $message->conversation, [
                'message' => [$message->body, null],
                ...($message->files->isEmpty() ? [] : ['files' => [$message->files->implode('original_name', ', '), null]]),
            ]);
            $message->delete();
            ConversationUpdated::dispatch($message->conversation);
        });
    }

    /** A muted chat sends no emails and is not counted in the menu. */
    public function mute(Conversation $conversation, User $user, bool $muted): void
    {
        $conversation->members()->where('user_id', $user->id)->update(['muted_at' => $muted ? now() : null]);
    }

    public function markRead(Conversation $conversation, User $user): void
    {
        $latest = $conversation->messages()->max('id');

        if ($latest === null) {
            return;
        }

        $changed = $conversation->members()
            ->where('user_id', $user->id)
            ->where(fn ($member) => $member->whereNull('last_read_message_id')->orWhere('last_read_message_id', '<', $latest))
            ->update(['last_read_message_id' => $latest]);

        if ($changed > 0) {
            ConversationUpdated::dispatch($conversation);
        }
    }

    /** @return bool Whether they joined just now. */
    public function addMember(Conversation $conversation, ?int $userId, string $role = ConversationMember::MEMBER): bool
    {
        if ($userId === null) {
            return false;
        }

        $member = ConversationMember::query()->firstOrNew(['conversation_id' => $conversation->id, 'user_id' => $userId]);
        $joins = ! $member->exists || $member->left_at !== null;
        $member->fill(['role' => $role, 'left_at' => null])->save();

        if ($joins) {
            $this->audit->record(Auth::user(), 'chat.member_added', $conversation, ['member' => [null, $member->user->name]]);
        }

        return $joins;
    }

    /** Someone replaced on the inquiry, or no longer the lead owner, leaves. Their messages stay. */
    public function removeMember(Conversation $conversation, int $userId): void
    {
        $member = ConversationMember::query()->where(['conversation_id' => $conversation->id, 'user_id' => $userId])->whereNull('left_at')->first();

        if ($member !== null) {
            $member->update(['left_at' => now()]);
            $this->audit->record(Auth::user(), 'chat.member_removed', $conversation, ['member' => [$member->user->name, null]]);
        }
    }

    /** Staff join when their part of the inquiry starts, and everyone in the chat sees who joined: "Rhea Santos (Records) joined the chat." */
    public function join(?Conversation $conversation, User $user, string $team): void
    {
        if ($conversation !== null && $this->addMember($conversation, $user->id)) {
            // The Administrator can do every team's work, and is in none of them.
            $team = $user->isAdministrator() ? 'Administrator' : $team;
            $this->post($conversation, "{$user->name} ({$team}) joined the chat.");
        }
    }

    /**
     * Staff are emailed about a chat they leave unread. Only the first unread
     * message starts an email, so several in a row send one. What the system
     * posts does not count.
     */
    private function emailWhoHasNotRead(Conversation $conversation, Message $message): void
    {
        $members = $conversation->members()
            ->with('user')
            ->where('user_id', '!=', $message->sender_id)
            ->whereNull('muted_at')
            ->get();

        foreach ($members as $member) {
            $alreadyUnread = $conversation->messages()
                ->where('id', '>', $member->last_read_message_id ?? 0)
                ->where('id', '<', $message->id)
                ->whereNotNull('sender_id')
                ->where('sender_id', '!=', $member->user_id)
                ->exists();

            if (! $alreadyUnread && $member->user->isStaff() && $member->user->wantsEmail()) {
                EmailUnreadChat::dispatch($message, $member->user)
                    ->delay(now()->addMinutes(EmailUnreadChat::WAIT_MINUTES))
                    ->afterCommit();
            }
        }
    }
}
