<?php

namespace App\Http\Requests\Admin;

use App\Enums\Role;
use App\Models\User;
use App\Support\LocalTime;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Naming who approves while the owner is away. */
class BackupRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'owner_id' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                if (! User::role(Role::Owner->value)->active()->whereKey($value)->exists()) {
                    $fail('Choose the owner.');
                }
            }],
            'backup_id' => ['required', 'integer', 'different:owner_id', function (string $attribute, mixed $value, Closure $fail): void {
                $person = User::query()->active()->whereKey($value)->first();

                if ($person === null || ! $person->isStaff() || $person->isAdministrator()) {
                    $fail('Choose someone from the staff. The Administrator approves without being named.');
                }
            }],
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.LocalTime::now()->format('Y-m-d')],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'backup_id.required' => 'Choose who approves for the owner.',
            'backup_id.different' => 'Choose someone other than the owner.',
            'from.after_or_equal' => 'Start today or later.',
            'to.after_or_equal' => 'The last day cannot be before the first.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['from' => 'first day', 'to' => 'last day'];
    }
}
