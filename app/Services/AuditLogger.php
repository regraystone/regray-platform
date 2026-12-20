<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Request;

/**
 * Writes the audit log. Call it inside the transaction that makes the change,
 * so nothing changes without a record.
 */
class AuditLogger
{
    /**
     * @param  array<string, array{0: mixed, 1: mixed}>  $values  Each field's value before and after.
     */
    public function record(?User $by, string $event, Model $subject, array $values = [], ?string $reason = null): AuditLog
    {
        $log = AuditLog::create([
            'user_id' => $by?->id,
            'role' => $by?->getRoleNames()->first(),
            'event' => $event,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'reason' => $reason,
            'ip_address' => $by === null ? null : Request::ip(),
            'created_at' => Date::now(),
        ]);

        foreach ($values as $field => [$old, $new]) {
            $log->values()->create([
                'field' => $field,
                'old_value' => $this->text($old),
                'new_value' => $this->text($new),
            ]);
        }

        return $log;
    }

    private function text(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            $value instanceof BackedEnum => (string) $value->value,
            // Otherwise false would be stored as an empty string.
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value) || $value instanceof \Stringable => (string) $value,
            default => (string) json_encode($value),
        };
    }
}
