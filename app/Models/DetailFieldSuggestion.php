<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A sample answer shown beside a number or text question, such as 8 seaters
 * with the table size they take.
 *
 * @property int $id
 * @property int $detail_field_id
 * @property string $value
 * @property string|null $note
 */
#[Fillable(['detail_field_id', 'value', 'note', 'sort_order'])]
class DetailFieldSuggestion extends Model {}
