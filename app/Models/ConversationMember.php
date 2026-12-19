<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Who is in a chat, and the last message they read.
 *
 * @property int $id
 * @property int $conversation_id
 * @property int $user_id
 * @property string $role
 * @property int|null $last_read_message_id
 * @property Carbon|null $muted_at
 * @property Carbon|null $left_at
 * @property-read User $user
 */
#[Fillable(['conversation_id', 'user_id', 'role', 'last_read_message_id', 'muted_at', 'left_at'])]
class ConversationMember extends Model
{
    public const string MEMBER = 'member';

    /** Reads the chat but does not write in it, as the lead owner in a group chat. */
    public const string READER = 'reader';

    protected function casts(): array
    {
        return ['muted_at' => 'datetime', 'left_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
