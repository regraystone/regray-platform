<?php

namespace App\Models;

use App\Enums\InquiryStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Every status an inquiry has had.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property InquiryStatus $status
 * @property string|null $reason
 * @property int|null $changed_by
 * @property Carbon $changed_at
 * @property-read User|null $changedBy
 */
#[Fillable(['inquiry_id', 'status', 'reason', 'changed_by', 'changed_at'])]
class InquiryStatusHistory extends Model
{
    protected $table = 'inquiry_status_history';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['status' => InquiryStatus::class, 'changed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
