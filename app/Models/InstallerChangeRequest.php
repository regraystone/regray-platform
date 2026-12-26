<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The Project Coordinator asks the Installation Coordinator to reassign an
 * installer, such as one already booked on those dates. It is resolved when
 * that installer comes off the project.
 *
 * @property int $id
 * @property int $installer_assignment_id
 * @property int $requested_by
 * @property string $reason
 * @property Carbon|null $resolved_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read InstallerAssignment $assignment
 * @property-read User $requestedBy
 */
#[Fillable(['installer_assignment_id', 'requested_by', 'reason', 'resolved_at'])]
class InstallerChangeRequest extends Model
{
    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    /** @param  Builder<self>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    /** @return BelongsTo<InstallerAssignment, $this> */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(InstallerAssignment::class, 'installer_assignment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
