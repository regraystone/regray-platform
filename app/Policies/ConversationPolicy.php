<?php

namespace App\Policies;

use App\Enums\ConversationType;
use App\Enums\Permission;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\User;

/**
 * Members read a chat. Any Marketing user reads the chat of an unclaimed lead,
 * but only its owner replies. The Owner reads every group chat.
 */
class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        if ($this->membership($user, $conversation) !== null) {
            return true;
        }

        if ($conversation->type === ConversationType::Inquiry) {
            return $user->can(Permission::ChatsReadAll->value);
        }

        $lead = $conversation->client?->lead;

        return $lead !== null && $lead->owner_id === null && $user->can(Permission::LeadsClaim->value);
    }

    public function send(User $user, Conversation $conversation): bool
    {
        return $user->can(Permission::ChatsSend->value)
            && $this->membership($user, $conversation)?->role === ConversationMember::MEMBER;
    }

    private function membership(User $user, Conversation $conversation): ?ConversationMember
    {
        return $conversation->members->firstWhere('user_id', $user->id);
    }
}
