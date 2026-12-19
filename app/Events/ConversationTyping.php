<?php

namespace App\Events;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/** Someone is writing in a chat. Goes to its other members only, and is never saved. */
class ConversationTyping implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    public function __construct(private readonly Conversation $conversation, private readonly User $user) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_values($this->conversation->members()
            ->where('user_id', '!=', $this->user->id)
            ->pluck('user_id')
            ->map(fn (int $userId): PrivateChannel => new PrivateChannel("App.Models.User.{$userId}"))
            ->all());
    }

    public function broadcastAs(): string
    {
        return 'conversation.typing';
    }

    /** @return array{id: int, name: string} */
    public function broadcastWith(): array
    {
        return ['id' => $this->conversation->id, 'name' => $this->user->name];
    }
}
