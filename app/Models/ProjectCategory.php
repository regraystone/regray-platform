<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A category of finished projects, such as Wall Accents.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property int|null $image_file_id
 * @property int $sort_order
 */
#[Fillable(['slug', 'name', 'image_file_id', 'sort_order'])]
class ProjectCategory extends Model
{
    /** @return BelongsTo<File, $this> */
    public function image(): BelongsTo
    {
        return $this->belongsTo(File::class, 'image_file_id');
    }
}
