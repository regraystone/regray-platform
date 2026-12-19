<?php

namespace App\Http\Requests\Marketing;

use App\Enums\LeadSource;
use App\Enums\Permission;
use App\Services\LeadService;
use App\Support\PhoneNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permission::ClientsCreate->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30', $this->realPhone(...), $this->notOnFile(...)],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'source' => ['required', Rule::in(array_column(LeadSource::outside(), 'value'))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'different_person' => ['boolean'],
        ];
    }

    /** @return array{full_name: string, company: string|null, phone: string, email: string|null, source: string, notes: string|null} */
    public function client(): array
    {
        return [
            'full_name' => $this->string('full_name')->toString(),
            'company' => $this->validated('company'),
            'phone' => $this->string('phone')->toString(),
            'email' => $this->validated('email'),
            'source' => $this->string('source')->toString(),
            'notes' => $this->validated('notes'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['full_name' => 'name', 'phone' => 'cell phone', 'source' => 'how they reached us'];
    }

    private function realPhone(string $attribute, mixed $value, Closure $fail): void
    {
        if (preg_match('/^0\d{8,10}$/', PhoneNumber::normalize((string) $value)) !== 1) {
            $fail('Enter a Philippine phone number, such as 0917 555 0142.');
        }
    }

    /** Checked again here, since the page's own check can be skipped. */
    private function notOnFile(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->boolean('different_person')) {
            return;
        }

        $client = app(LeadService::class)->onFile((string) $value, $this->string('email')->toString());

        if ($client !== null) {
            $fail("{$client->full_name} is already on file with this phone or email. Use the existing record, or say it is a different person.");
        }
    }
}
