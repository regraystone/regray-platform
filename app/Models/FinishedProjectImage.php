<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $finished_project_id
 * @property int $file_id
 * @property int $position
 * @property-read File $file
 */
#[Fillable(['finished_project_id', 'file_id', 'position'])]
class FinishedProjectImage extends Model
{
    /** @return BelongsTo<File, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }
}
