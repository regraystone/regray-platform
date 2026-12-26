<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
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
 * @property int|null $reply_to_id
 * @property Carbon|null $edited_at
 * @property Carbon $created_at
 * @property-read Conversation $conversation
 * @property-read User|null $sender
 * @property-read Collection<int, File> $files
 * @property-read Message|null $replyTo
 * @property-read MessageCard|null $card
 */
#[Fillable(['conversation_id', 'sender_id', 'type', 'body', 'reply_to_id', 'edited_at'])]
class Message extends Model
{
    use SoftDeletes;

    public const string TEXT = 'text';

    public const string SYSTEM = 'system';

    /** Shows a quotation or a site visit. Posted by the system. */
    public const string CARD = 'card';

    /** The automatic reply to a client who wrote outside business hours. It has no sender. */
    public const string AWAY = 'away';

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

    /** @return BelongsTo<self, $this> */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    /** @return HasOne<MessageCard, $this> */
    public function card(): HasOne
    {
        return $this->hasOne(MessageCard::class);
    }

    /** @return BelongsToMany<File, $this> */
    public function files(): BelongsToMany
    {
        return $this->belongsToMany(File::class, 'message_files');
    }
}
