<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A question's listing of a library choice, in its place in the list. Its
 * name, picture and kind are the choice's. One taken off the question is
 * archived, since sent inquiries keep it.
 *
 * @property int $id
 * @property int $detail_field_id
 * @property int $choice_id
 * @property int $sort_order
 * @property-read Choice $choice
 */
#[Fillable(['detail_field_id', 'choice_id', 'sort_order', 'archived_at'])]
class DetailFieldOption extends Model
{
    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    /** @return BelongsTo<Choice, $this> */
    public function choice(): BelongsTo
    {
        return $this->belongsTo(Choice::class);
    }
}
