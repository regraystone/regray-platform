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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Opens chats, posts in them and keeps who read what. */
class ConversationService
{
    public function __construct(private readonly PrivateFiles $files) {}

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
    public function send(Conversation $conversation, User $sender, ?string $body, array $files = []): Message
    {
        $message = DB::transaction(function () use ($conversation, $sender, $body, $files): Message {
            $message = $conversation->messages()->create([
                'sender_id' => $sender->id,
                'type' => Message::TEXT,
                'body' => $body,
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

        // A client's first message opens their lead, for any Marketing user to claim.
        if ($conversation->type === ConversationType::Team && $conversation->client?->user_id === $sender->id) {
            app(LeadService::class)->openFor($conversation->client, LeadSource::Chat);
        }

        return $message;
    }

    /** A message from the system itself. */
    public function post(Conversation $conversation, string $body): Message
    {
        $message = $conversation->messages()->create(['type' => Message::SYSTEM, 'body' => $body]);
        ConversationUpdated::dispatch($conversation);

        return $message;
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

    public function addMember(Conversation $conversation, ?int $userId, string $role = ConversationMember::MEMBER): void
    {
        if ($userId === null) {
            return;
        }

        ConversationMember::query()->updateOrCreate(
            ['conversation_id' => $conversation->id, 'user_id' => $userId],
            ['role' => $role, 'left_at' => null],
        );
    }

    /**
     * Staff are emailed about a chat they leave unread. Only the first unread
     * message starts an email, so several in a row send one.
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
                ->where(fn ($query) => $query->whereNull('sender_id')->orWhere('sender_id', '!=', $member->user_id))
                ->exists();

            if (! $alreadyUnread && $member->user->isStaff() && $member->user->wantsEmail()) {
                EmailUnreadChat::dispatch($message, $member->user)
                    ->delay(now()->addMinutes(EmailUnreadChat::WAIT_MINUTES))
                    ->afterCommit();
            }
        }
    }
}
