<?php

namespace App\Models;

use App\Enums\SiteVisitDecision;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The client's answer to a site visit, given in the app or recorded for them.
 *
 * @property int $id
 * @property int $site_visit_id
 * @property SiteVisitDecision $decision
 * @property string|null $reason
 * @property int|null $recorded_by
 * @property Carbon $responded_at
 * @property int|null $proof_file_id
 * @property Carbon|null $preferred_at The date they would rather have
 * @property-read SiteVisit $visit
 * @property-read User|null $recordedBy Who recorded it for a client with no account
 * @property-read File|null $proof
 */
#[Fillable(['site_visit_id', 'decision', 'reason', 'recorded_by', 'responded_at', 'proof_file_id', 'preferred_at'])]
class SiteVisitResponse extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['decision' => SiteVisitDecision::class, 'responded_at' => 'datetime', 'preferred_at' => 'datetime'];
    }

    /** @return BelongsTo<SiteVisit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(SiteVisit::class, 'site_visit_id');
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
        return trim(($this->preferred_at === null ? '' : 'Prefers '.$this->prefers().'. ').$this->reason) ?: null;
    }

    public function prefers(): ?string
    {
        return $this->preferred_at === null ? null : LocalTime::day($this->preferred_at).', '.LocalTime::clock($this->preferred_at);
    }
}
