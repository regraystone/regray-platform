<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A use for a stone type, such as "Kitchen islands".
 *
 * @property int $id
 * @property string $name
 */
#[Fillable(['name'])]
class Application extends Model {}
