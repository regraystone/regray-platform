<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One change, kept for good. Written through App\Services\AuditLogger.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $role
 * @property string $event
 * @property string $subject_type
 * @property int $subject_id
 * @property string|null $reason
 * @property string|null $ip_address
 * @property Carbon $created_at
 * @property-read User|null $user
 * @property-read Collection<int, AuditLogValue> $values
 */
#[Fillable(['user_id', 'role', 'event', 'subject_type', 'subject_id', 'reason', 'ip_address', 'created_at'])]
class AuditLog extends Model
{
    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('An audit log entry is never changed.'));
        static::deleting(fn () => throw new LogicException('An audit log entry is never deleted.'));
    }

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return HasMany<AuditLogValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(AuditLogValue::class);
    }
}
