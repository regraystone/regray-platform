<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property int $sort_order
 */
#[Fillable(['slug', 'name', 'sort_order'])]
class FurnitureType extends Model {}
