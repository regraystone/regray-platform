<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of what a service includes, shown under it on the inquiry form.
 *
 * @property int $id
 * @property int $service_id
 * @property int $position
 * @property string $text
 */
#[Fillable(['service_id', 'position', 'text'])]
class ServiceFeature extends Model {}
