<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A photo of one stone or returned piece of furniture. The main one is at position 0.
 *
 * @property int $id
 * @property int $stock_item_id
 * @property int $file_id
 * @property int $position
 * @property-read File $file
 */
#[Fillable(['stock_item_id', 'file_id', 'position'])]
class StockItemPhoto extends Model
{
    /** @return BelongsTo<File, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }
}
