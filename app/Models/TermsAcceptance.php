<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A user agreeing to one version of the Terms & Conditions. These records are
 * never changed or deleted.
 *
 * @property int $id
 * @property int $user_id
 * @property int $legal_document_id
 * @property string $source
 * @property string|null $ip_address
 * @property Carbon $accepted_at
 */
#[Fillable(['user_id', 'legal_document_id', 'source', 'ip_address', 'accepted_at'])]
class TermsAcceptance extends Model
{
    /** Agreed while creating an account. */
    public const string SOURCE_REGISTRATION = 'registration';

    /** Agreed while creating an account with Google. */
    public const string SOURCE_GOOGLE_SIGN_UP = 'google_sign_up';

    /** Agreed to a new version, at the "We updated our Terms" step. */
    public const string SOURCE_TERMS_UPDATE = 'terms_update';

    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A Terms acceptance cannot be changed.'));
        static::deleting(fn () => throw new LogicException('A Terms acceptance cannot be deleted.'));
    }

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<LegalDocument, $this> */
    public function legalDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class);
    }
}
