<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A chat message. The system's own messages have no sender.
 *
 * @property int $id
 * @property int $conversation_id
 * @property int|null $sender_id
 * @property string $type
 * @property string|null $body
 * @property Carbon $created_at
 * @property-read Conversation $conversation
 * @property-read User|null $sender
 * @property-read Collection<int, File> $files
 */
#[Fillable(['conversation_id', 'sender_id', 'type', 'body', 'reply_to_id', 'edited_at'])]
class Message extends Model
{
    use SoftDeletes;

    public const string TEXT = 'text';

    public const string SYSTEM = 'system';

    protected function casts(): array
    {
        return ['edited_at' => 'datetime'];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /** @return BelongsToMany<File, $this> */
    public function files(): BelongsToMany
    {
        return $this->belongsToMany(File::class, 'message_files');
    }
}
