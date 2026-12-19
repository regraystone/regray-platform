<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One listed answer of a question. One no longer offered is made inactive,
 * since sent inquiries keep it.
 *
 * @property int $id
 * @property int $detail_field_id
 * @property string $slug
 * @property string $name
 * @property string|null $description
 * @property bool $is_custom
 * @property bool $is_active
 */
#[Fillable(['detail_field_id', 'slug', 'name', 'description', 'is_custom', 'sort_order', 'is_active'])]
class DetailFieldOption extends Model
{
    protected function casts(): array
    {
        return ['is_custom' => 'boolean', 'is_active' => 'boolean'];
    }
}
