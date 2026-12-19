<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A staff note on an inquiry.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property int|null $user_id
 * @property string $body
 * @property Carbon $created_at
 * @property-read User|null $user
 */
#[Fillable(['inquiry_id', 'user_id', 'body'])]
class InquiryNote extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
