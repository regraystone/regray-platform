<?php

namespace App\Models;

use App\Enums\LegalDocumentType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One version of a legal page. The latest published version of each type is
 * the one in force. Versions are never changed once published.
 *
 * @property int $id
 * @property LegalDocumentType $type
 * @property int $version
 * @property string $body
 * @property string|null $changes
 * @property Carbon|null $published_at
 */
#[Fillable(['type', 'version', 'body', 'changes', 'published_at'])]
class LegalDocument extends Model
{
    protected function casts(): array
    {
        return ['type' => LegalDocumentType::class, 'published_at' => 'datetime'];
    }

    /** The version in force of this type, if one is published. */
    public static function current(LegalDocumentType $type): ?self
    {
        return self::query()
            ->where('type', $type)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->orderByDesc('version')
            ->first();
    }
}
