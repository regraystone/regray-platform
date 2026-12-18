<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A product photo. The first, at position 0, is the cover.
 *
 * @property int $id
 * @property int $product_id
 * @property int $file_id
 * @property int $position
 * @property-read File $file
 */
#[Fillable(['product_id', 'file_id', 'position'])]
class ProductImage extends Model
{
    /** @return BelongsTo<File, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }
}
