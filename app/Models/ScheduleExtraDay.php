<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A Sunday or holiday the team works on a project.
 *
 * @property int $id
 * @property int $schedule_project_id
 * @property Carbon $work_date
 * @property-read ScheduleProject $scheduleProject
 */
#[Fillable(['schedule_project_id', 'work_date'])]
class ScheduleExtraDay extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['work_date' => 'date'];
    }

    /** @return BelongsTo<ScheduleProject, $this> */
    public function scheduleProject(): BelongsTo
    {
        return $this->belongsTo(ScheduleProject::class);
    }
}
