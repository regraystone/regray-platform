<?php

namespace App\Http\Requests\Marketing;

use App\Enums\Role;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class QualifyInquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('qualify', $this->route('inquiry'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sales_id' => ['required', 'integer', self::hasRole(Role::Sales)],
            'draftsman_id' => ['required', 'integer', self::hasRole(Role::Draftsman)],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['sales_id' => 'sales person', 'draftsman_id' => 'draftsman'];
    }

    /** An active account with this role. */
    public static function hasRole(Role $role): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($role): void {
            if (! User::role($role->value)->active()->whereKey($value)->exists()) {
                $fail("Pick a {$role->label()} person from the list.");
            }
        };
    }
}
