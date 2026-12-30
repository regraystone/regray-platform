<?php

namespace App\Models;

use App\Enums\LoyaltyEntryType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One change to a client’s points. Their sum is what the client has. An entry
 * is never edited, and goes only with its client. Wrong opening points can be
 * removed while they are the only entry.
 *
 * @property int $id
 * @property int $client_id
 * @property int|null $inquiry_id
 * @property LoyaltyEntryType $type
 * @property int $points
 * @property string $point_value What a point was worth that day.
 * @property Carbon $created_at
 * @property-read Client $client
 * @property-read Inquiry|null $inquiry
 */
#[Fillable(['client_id', 'inquiry_id', 'type', 'points', 'point_value'])]
class LoyaltyEntry extends Model
{
    public const ?string UPDATED_AT = null;

    protected function casts(): array
    {
        return ['type' => LoyaltyEntryType::class, 'points' => 'integer', 'point_value' => 'decimal:2'];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }
}
