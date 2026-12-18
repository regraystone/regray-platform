<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One detail on a product's page, such as "Table shape: Oval".
 *
 * @property int $id
 * @property int $product_id
 * @property string $label
 * @property string $value
 * @property int $position
 */
#[Fillable(['product_id', 'label', 'value', 'position'])]
class ProductSpec extends Model {}
