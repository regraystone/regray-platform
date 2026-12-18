<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A care and maintenance tip for a stone type.
 *
 * @property int $id
 * @property string $tip
 */
#[Fillable(['tip'])]
class CareTip extends Model {}
