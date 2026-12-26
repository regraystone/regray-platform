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
 * One installer on one project. The Project Coordinator sets its dates with
 * the schedule. A removed one stays, with its reason.
 *
 * @property int $id
 * @property int $inquiry_project_id
 * @property int $installer_id
 * @property bool $is_lead
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property int $assigned_by
 * @property Carbon|null $removed_at
 * @property string|null $removal_reason
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read InquiryProject $project
 * @property-read Installer $installer
 * @property-read User $assignedBy
 * @property-read Collection<int, InstallerChangeRequest> $changeRequests
 */
#[Fillable(['inquiry_project_id', 'installer_id', 'is_lead', 'starts_on', 'ends_on', 'assigned_by', 'removed_at', 'removal_reason'])]
class InstallerAssignment extends Model
{
    protected function casts(): array
    {
        return ['is_lead' => 'boolean', 'starts_on' => 'date', 'ends_on' => 'date', 'removed_at' => 'datetime'];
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
            ->whereHas('project.inquiry', fn (Builder $inquiry) => $inquiry->whereIn('status', InquiryStatus::open()));
    }

    /** @return BelongsTo<InquiryProject, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(InquiryProject::class, 'inquiry_project_id');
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
