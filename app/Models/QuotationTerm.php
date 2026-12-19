<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One of the other terms printed on a quotation, as it was when the quotation
 * was made. A line that starts with "- " is a point under the one above it.
 *
 * @property int $id
 * @property int $quotation_id
 * @property int $position
 * @property string $body
 */
#[Fillable(['quotation_id', 'position', 'body'])]
class QuotationTerm extends Model
{
    public $timestamps = false;
}
