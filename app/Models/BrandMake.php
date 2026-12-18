<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Something a brand makes, such as "Kitchens".
 *
 * @property int $id
 * @property int $brand_id
 * @property string $name
 * @property int $sort_order
 */
#[Fillable(['brand_id', 'name', 'sort_order'])]
class BrandMake extends Model {}
