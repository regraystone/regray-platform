<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Who approves for the owner, and until when. Changed only through
 * App\Services\ApprovalBackups. A period that is over is kept.
 *
 * @property int $id
 * @property int $owner_id
 * @property int $backup_id
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property-read User $owner
 * @property-read User $backup
 */
#[Fillable(['owner_id', 'backup_id', 'starts_at', 'ends_at'])]
class ApprovalBackup extends Model
{
    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<User, $this> */
    public function backup(): BelongsTo
    {
        return $this->belongsTo(User::class, 'backup_id');
    }

    /**
     * Those that count now.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->where('starts_at', '<=', now())->where('ends_at', '>', now());
    }

    /**
     * Those that count now or later.
     *
     * @param  Builder<self>  $query
     */
    public function scopeNotOver(Builder $query): void
    {
        $query->where('ends_at', '>', now());
    }
}
