<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of a brand page's fact list, such as "Founded: 1967".
 *
 * @property int $id
 * @property int $brand_id
 * @property string $label
 * @property string $value
 * @property int $sort_order
 */
#[Fillable(['brand_id', 'label', 'value', 'sort_order'])]
class BrandFact extends Model {}
