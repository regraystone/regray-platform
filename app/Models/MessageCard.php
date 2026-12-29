<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * The quotation, site visit, schedule, payment request or payment a chat card shows.
 *
 * @property int $id
 * @property int $message_id
 * @property string $subject_type
 * @property int $subject_id
 * @property-read Model|null $subject
 */
#[Fillable(['message_id', 'subject_type', 'subject_id'])]
class MessageCard extends Model
{
    public $timestamps = false;

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
