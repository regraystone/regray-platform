<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One change of a user's "Email me about new messages and updates" switch.
 * The latest row is the current setting. Rows are never changed or deleted.
 *
 * @property int $id
 * @property int $user_id
 * @property bool $is_on
 * @property string $source
 * @property string|null $ip_address
 * @property Carbon $changed_at
 */
#[Fillable(['user_id', 'is_on', 'source', 'ip_address', 'changed_at'])]
class EmailPreference extends Model
{
    /** Chosen while creating an account. */
    public const string SOURCE_REGISTRATION = 'registration';

    /** Chosen while creating an account with Google. */
    public const string SOURCE_GOOGLE_SIGN_UP = 'google_sign_up';

    /** Changed later, with the switch itself. */
    public const string SOURCE_SETTINGS = 'settings';

    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('An email preference cannot be changed.'));
        static::deleting(fn () => throw new LogicException('An email preference cannot be deleted.'));
    }

    protected function casts(): array
    {
        return ['is_on' => 'boolean', 'changed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
