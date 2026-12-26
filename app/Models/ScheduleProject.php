<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The target dates of one project in one version of the schedule.
 *
 * @property int $id
 * @property int $schedule_id
 * @property int $inquiry_project_id
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property-read Schedule $schedule
 * @property-read InquiryProject $project
 * @property-read Collection<int, ScheduleExtraDay> $extraDays
 */
#[Fillable(['schedule_id', 'inquiry_project_id', 'starts_on', 'ends_on'])]
class ScheduleProject extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    /** @return BelongsTo<Schedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    /** @return BelongsTo<InquiryProject, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(InquiryProject::class, 'inquiry_project_id');
    }

    /** @return HasMany<ScheduleExtraDay, $this> */
    public function extraDays(): HasMany
    {
        return $this->hasMany(ScheduleExtraDay::class)->orderBy('work_date');
    }
}
