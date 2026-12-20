<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Extra account details.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $phone
 * @property int|null $photo_file_id
 * @property bool $must_change_password
 * @property Carbon|null $deactivated_at
 * @property Carbon|null $delete_after
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'phone', 'photo_file_id', 'must_change_password', 'deactivated_at', 'delete_after'])]
class UserProfile extends Model
{
    protected function casts(): array
    {
        return ['must_change_password' => 'boolean', 'deactivated_at' => 'datetime', 'delete_after' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<File, $this> */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(File::class, 'photo_file_id');
    }
}
