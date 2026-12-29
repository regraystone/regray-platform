<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A sign-in that was refused. It never holds the password or the code typed.
 *
 * @property int $id
 * @property int|null $user_id Null when no account has the email
 * @property string|null $email Null when what was typed is not an email address, as it may be a password
 * @property bool $is_code The password was right, and the two-factor code was not
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $created_at
 * @property-read User|null $user
 */
#[Fillable(['user_id', 'email', 'is_code', 'ip_address', 'user_agent'])]
class FailedSignIn extends Model
{
    use MassPrunable;

    public const int KEEP_DAYS = 30;

    public const null UPDATED_AT = null;

    /** Keeps one, from the request that was refused. */
    public static function keep(?User $user, mixed $email, bool $isCode = false): void
    {
        $email = is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? mb_substr($email, 0, 255) : null;

        self::query()->create([
            'user_id' => $user?->id,
            'email' => $email,
            'is_code' => $isCode,
            'ip_address' => request()->ip(),
            'user_agent' => mb_substr((string) request()->userAgent(), 0, 500) ?: null,
        ]);
    }

    protected function casts(): array
    {
        return ['is_code' => 'boolean', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
