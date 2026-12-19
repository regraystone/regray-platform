<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One field a change touched, with its value before and after.
 *
 * @property int $id
 * @property int $audit_log_id
 * @property string $field
 * @property string|null $old_value
 * @property string|null $new_value
 */
#[Fillable(['audit_log_id', 'field', 'old_value', 'new_value'])]
class AuditLogValue extends Model
{
    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('An audit log entry is never changed.'));
        static::deleting(fn () => throw new LogicException('An audit log entry is never deleted.'));
    }
}
