<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The sales person or draftsman assigned to an inquiry. Someone replaced
 * keeps their row, with the date and reason.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property int $user_id
 * @property Role $role
 * @property int|null $assigned_by
 * @property Carbon $assigned_at
 * @property Carbon|null $removed_at
 * @property string|null $reason
 * @property-read User $user
 * @property-read Inquiry $inquiry
 */
#[Fillable(['inquiry_id', 'user_id', 'role', 'assigned_by', 'assigned_at', 'removed_at', 'reason'])]
class InquiryStaff extends Model
{
    protected $table = 'inquiry_staff';

    protected function casts(): array
    {
        return ['role' => Role::class, 'assigned_at' => 'datetime', 'removed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }
}
