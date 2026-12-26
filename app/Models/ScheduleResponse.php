<?php

namespace App\Models;

use App\Enums\ScheduleDecision;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The client's answer to one version of the schedule, given in the app or
 * recorded for them.
 *
 * @property int $id
 * @property int $schedule_id
 * @property ScheduleDecision $decision
 * @property string|null $reason
 * @property int|null $recorded_by
 * @property Carbon $responded_at
 * @property int|null $proof_file_id
 * @property-read Schedule $schedule
 * @property-read User|null $recordedBy Who recorded it for a client who answered outside the app
 * @property-read File|null $proof
 */
#[Fillable(['schedule_id', 'decision', 'reason', 'recorded_by', 'responded_at', 'proof_file_id'])]
class ScheduleResponse extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['decision' => ScheduleDecision::class, 'responded_at' => 'datetime'];
    }

    /** @return BelongsTo<Schedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return BelongsTo<File, $this> */
    public function proof(): BelongsTo
    {
        return $this->belongsTo(File::class, 'proof_file_id');
    }
}
