<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The wording new quotations start from. A change applies to new quotations
 * only.
 *
 * @property int $id
 * @property int $position
 * @property string $body
 */
#[Fillable(['position', 'body'])]
class QuotationTermTemplate extends Model {}
