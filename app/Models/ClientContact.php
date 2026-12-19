<?php

namespace App\Models;

use App\Enums\ContactType;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One phone number or email address of a client.
 *
 * @property int $id
 * @property int $client_id
 * @property ContactType $type
 * @property string $value
 * @property-read Client $client
 */
#[Fillable(['client_id', 'type', 'value'])]
class ClientContact extends Model
{
    protected function casts(): array
    {
        return ['type' => ContactType::class];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** The value as it is stored and searched. */
    public static function normalize(ContactType $type, string $value): string
    {
        return $type === ContactType::Phone ? PhoneNumber::normalize($value) : mb_strtolower(trim($value));
    }
}
