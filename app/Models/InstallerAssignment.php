<?php

namespace App\Models;

use App\Enums\InquiryStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The installer of an inquiry. The Project Coordinator sets its dates with
 * the schedule. A removed one stays, with its reason.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property int $installer_id
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property int $assigned_by
 * @property Carbon|null $removed_at
 * @property string|null $removal_reason
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Inquiry $inquiry
 * @property-read Installer $installer
 * @property-read User $assignedBy
 * @property-read Collection<int, InstallerChangeRequest> $changeRequests
 */
#[Fillable(['inquiry_id', 'installer_id', 'starts_on', 'ends_on', 'assigned_by', 'removed_at', 'removal_reason'])]
class InstallerAssignment extends Model
{
    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'removed_at' => 'datetime'];
    }

    /** @param  Builder<self>  $query */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull('removed_at');
    }

    /**
     * On an inquiry that is still open, so the installer is booked for it.
     *
     * @param  Builder<self>  $query
     */
    public function scopeBooked(Builder $query): void
    {
        $query->whereNull('removed_at')
            ->whereHas('inquiry', fn (Builder $inquiry) => $inquiry->whereIn('status', InquiryStatus::open()));
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<Installer, $this> */
    public function installer(): BelongsTo
    {
        return $this->belongsTo(Installer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /** @return HasMany<InstallerChangeRequest, $this> */
    public function changeRequests(): HasMany
    {
        return $this->hasMany(InstallerChangeRequest::class)->orderBy('id');
    }
}
