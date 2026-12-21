<?php

namespace App\Http\Requests\Owner;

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
            'backup_id' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                $person = User::query()->active()->whereKey($value)->first();

                if ($person === null || ! $person->isStaff() || $person->is($this->user())) {
                    $fail('Choose someone from the staff.');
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
            'backup_id.required' => 'Choose who approves for you.',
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
