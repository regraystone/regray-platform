<?php

namespace App\Models;

use App\Enums\ConversationType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A chat. `client_id` is set for a client's team chat and `inquiry_id` for an
 * inquiry's group chat.
 *
 * @property int $id
 * @property ConversationType $type
 * @property int|null $client_id
 * @property int|null $inquiry_id
 * @property-read Client|null $client
 * @property-read Inquiry|null $inquiry
 * @property-read Message|null $latestMessage
 * @property-read Message|null $latestWritten
 * @property-read Collection<int, ConversationMember> $members
 * @property-read Collection<int, Message> $messages
 */
#[Fillable(['type', 'client_id', 'inquiry_id'])]
class Conversation extends Model
{
    protected function casts(): array
    {
        return ['type' => ConversationType::class];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return HasMany<ConversationMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(ConversationMember::class)->whereNull('left_at');
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** @return HasOne<Message, $this> */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    /**
     * The latest one a person wrote, past what the system posted.
     *
     * @return HasOne<Message, $this>
     */
    public function latestWritten(): HasOne
    {
        return $this->hasOne(Message::class)->ofMany(['id' => 'max'], fn (Builder $query) => $query->whereNotNull('sender_id'));
    }
}
