<?php

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

// New and claimed leads, for everyone who can claim one.
Broadcast::channel('marketing', fn (User $user): bool => $user->can(Permission::LeadsClaim->value));

// Messages in every group chat, for the Owner.
Broadcast::channel('group-chats', fn (User $user): bool => $user->can(Permission::ChatsReadAll->value));
