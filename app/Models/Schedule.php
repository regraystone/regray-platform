<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One version of an inquiry's schedule, as it was sent to the client. A newer
 * version replaces it, and an approved one stays in force until the next is
 * approved.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property int $version
 * @property Carbon $delivery_starts_at
 * @property Carbon $delivery_ends_at
 * @property Carbon|null $installer_starts_on The installer's new days, kept here until the client approves this version. Null when they did not have to wait
 * @property Carbon|null $installer_ends_on
 * @property string|null $reason Why the dates changed from the version before
 * @property int $created_by
 * @property Carbon $sent_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Inquiry $inquiry
 * @property-read User $createdBy
 * @property-read Collection<int, ScheduleProject> $projects
 * @property-read ScheduleResponse|null $response
 */
#[Fillable(['inquiry_id', 'version', 'delivery_starts_at', 'delivery_ends_at', 'installer_starts_on', 'installer_ends_on', 'reason', 'created_by', 'sent_at'])]
class Schedule extends Model
{
    protected function casts(): array
    {
        return ['delivery_starts_at' => 'datetime', 'delivery_ends_at' => 'datetime', 'installer_starts_on' => 'date', 'installer_ends_on' => 'date', 'sent_at' => 'datetime'];
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ScheduleProject, $this> */
    public function projects(): HasMany
    {
        return $this->hasMany(ScheduleProject::class)->orderBy('starts_on')->orderBy('id');
    }

    /** @return HasOne<ScheduleResponse, $this> */
    public function response(): HasOne
    {
        return $this->hasOne(ScheduleResponse::class);
    }

    /** "Schedule 2". */
    public function name(): string
    {
        return "Schedule {$this->version}";
    }

    /** When every project in it is done. Reads projects. */
    public function endsOn(): ?CarbonInterface
    {
        return $this->projects->max('ends_on');
    }

    /** The dates of one project in it. Reads projects. */
    public function of(InquiryProject|int $project): ?ScheduleProject
    {
        $id = $project instanceof InquiryProject ? $project->id : $project;

        return $this->projects->firstWhere('inquiry_project_id', $id);
    }
}
