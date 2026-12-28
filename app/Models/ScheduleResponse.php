<?php

namespace App\Models;

use App\Enums\ScheduleDecision;
use App\Support\LocalTime;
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
 * @property Carbon|null $preferred_on The date they would rather have
 * @property-read Schedule $schedule
 * @property-read User|null $recordedBy Who recorded it for a client who answered outside the app
 * @property-read File|null $proof
 */
#[Fillable(['schedule_id', 'decision', 'reason', 'recorded_by', 'responded_at', 'proof_file_id', 'preferred_on'])]
class ScheduleResponse extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['decision' => ScheduleDecision::class, 'responded_at' => 'datetime', 'preferred_on' => 'date'];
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

    /** What they said, with the date they prefer: "Prefers Mon, Jan 25. We are away." */
    public function said(): ?string
    {
        return trim(($this->preferred_on === null ? '' : 'Prefers '.$this->prefers().'. ').$this->reason) ?: null;
    }

    public function prefers(): ?string
    {
        return $this->preferred_on?->format($this->preferred_on->year === LocalTime::now()->year ? 'D, M j' : 'D, M j, Y');
    }
}
