<?php

namespace App\Models;

use App\Enums\SiteVisitDecision;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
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
 */
#[Fillable(['site_visit_id', 'decision', 'reason', 'recorded_by', 'responded_at', 'proof_file_id'])]
class SiteVisitResponse extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['decision' => SiteVisitDecision::class, 'responded_at' => 'datetime'];
    }
}
