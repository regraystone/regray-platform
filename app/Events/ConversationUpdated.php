<?php

namespace App\Events;

use App\Enums\ConversationType;
use App\Models\Conversation;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A chat has a new message, or someone read it. Goes to each member, and to
 * all Marketing while the client's lead is unclaimed. Whoever reads every group
 * chat hears of those too. Only the chat's id is sent; each page then loads
 * what its user may see.
 */
class ConversationUpdated implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable;

    public function __construct(private readonly Conversation $conversation) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        $channels = [];

        foreach ($this->conversation->members()->pluck('user_id') as $userId) {
            $channels[] = new PrivateChannel("App.Models.User.{$userId}");
        }

        if ($this->conversation->type === ConversationType::Inquiry) {
            $channels[] = new PrivateChannel('group-chats');
        }

        $lead = $this->conversation->client?->lead;

        if ($lead !== null && $lead->owner_id === null) {
            $channels[] = new PrivateChannel('marketing');
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'conversation.updated';
    }

    /** @return array{id: int} */
    public function broadcastWith(): array
    {
        return ['id' => $this->conversation->id];
    }
}
