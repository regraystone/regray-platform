<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * What operations prepares for an inquiry: the file, and each line with its
 * cutting notes. Internal: the client never sees it.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property string $number
 * @property int|null $file_id
 * @property int $created_by
 * @property Carbon|null $issued_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Inquiry $inquiry
 * @property-read File|null $file
 * @property-read User $createdBy
 * @property-read Collection<int, JobOrderItem> $items
 */
#[Fillable(['inquiry_id', 'number', 'file_id', 'created_by', 'issued_at'])]
class JobOrder extends Model
{
    /** The first number is JO-0001. */
    public static function numberFor(int $id): string
    {
        return 'JO-'.str_pad((string) $id, 4, '0', STR_PAD_LEFT);
    }

    protected function casts(): array
    {
        return ['issued_at' => 'datetime'];
    }

    public function isIssued(): bool
    {
        return $this->issued_at !== null;
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<File, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<JobOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(JobOrderItem::class)->orderBy('id');
    }
}
