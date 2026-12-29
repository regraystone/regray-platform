<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A stone edge profile, such as Full Bullnose. An advisory one is the inquiry form's "advise me" answer.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property int|null $image_file_id
 * @property bool $is_advisory
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon|null $archived_at
 * @property-read File|null $image
 */
#[Fillable(['name', 'description', 'image_file_id', 'is_advisory', 'is_active', 'sort_order', 'archived_at'])]
class EdgeProfile extends Model
{
    protected function casts(): array
    {
        return ['is_advisory' => 'boolean', 'is_active' => 'boolean', 'archived_at' => 'datetime'];
    }

    /** @return BelongsTo<File, $this> */
    public function image(): BelongsTo
    {
        return $this->belongsTo(File::class, 'image_file_id');
    }

    /** @return BelongsToMany<StoneType, $this> */
    public function stoneTypes(): BelongsToMany
    {
        return $this->belongsToMany(StoneType::class);
    }
}
