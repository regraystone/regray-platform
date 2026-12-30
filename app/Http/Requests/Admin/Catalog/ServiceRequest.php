<?php

namespace App\Http\Requests\Admin\Catalog;

use App\Catalog\CatalogNames;
use App\Enums\Fulfillment;
use App\Enums\QuestionScope;
use App\Enums\QuotationUnit;
use App\Models\DetailField;
use App\Models\Service;
use App\Services\Catalog\CatalogFiles;
use App\Services\PriceList;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** A service, added or changed in its drawer. */
class ServiceRequest extends CatalogRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $service = $this->route('service');

        return [
            'name' => ['required', 'string', 'max:150', function (string $attribute, mixed $value, Closure $fail) use ($service): void {
                if (is_string($value) && CatalogNames::taken(Service::class, $value, $service instanceof Service ? $service->id : null)) {
                    $fail('Another service already has this name, maybe an archived one.');
                }
            }],
            'service_type_id' => ['required', 'integer', Rule::exists('service_types', 'id')->whereNull('archived_at')],
            'description' => ['required', 'string', 'max:500'],
            'price' => PriceList::PRICE_RULES,
            'unit' => ['nullable', 'required_with:price', Rule::enum(QuotationUnit::class)],
            'image' => ['nullable', ...CatalogFiles::RULES],
            'remove_image' => ['nullable', 'boolean'],
            'features' => ['nullable', 'array', 'max:8'],
            'features.*' => ['required', 'string', 'max:255'],
            'requires_stones' => ['required', 'boolean'],
            'stone_types' => ['nullable', 'array'],
            'stone_types.*' => ['integer', 'distinct', Rule::exists('stone_types', 'id')->whereNull('archived_at')],
            'fulfillment' => ['required', Rule::enum(Fulfillment::class)],
            'delivery_note' => ['nullable', 'string', 'max:500'],
            'schedule_note' => ['nullable', 'string', 'max:500'],
            'lead_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'asks_property_type' => ['required', 'boolean'],
            'offers_backlit' => ['required', 'boolean'],
            'is_application' => ['required', 'boolean'],
            'has_applications' => ['required', 'boolean'],
            'questions' => ['nullable', 'array', 'max:30'],
            'questions.*.id' => ['required', 'integer', 'distinct', Rule::exists('detail_fields', 'id')->whereNull('archived_at')],
            'questions.*.required' => ['required', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:32000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter the service’s name.',
            'service_type_id.required' => 'Choose its service type.',
            'description.required' => 'Describe the service.',
            'description.max' => 'Keep the description to 500 characters.',
            'unit.required_with' => 'Choose what the price is per.',
            'features.max' => 'List up to 8 lines.',
            'features.*.required' => 'Write the line.',
            'lead_days.max' => 'Enter 0 to 365 days.',
            'questions.*.id.distinct' => 'This question is already asked.',
        ];
    }

    /**
     * A service that needs stones has a stone type, and one that needs none
     * asks no stone-row question. An application does not ask which application.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $needsStones = $this->boolean('requires_stones');

            if ($needsStones && empty($this->input('stone_types'))) {
                $validator->errors()->add('stone_types', 'Choose the stone types it is made from.');
            }

            $asked = array_map(fn (mixed $question): int => (int) (is_array($question) ? ($question['id'] ?? 0) : 0), (array) $this->input('questions', []));

            if (! $needsStones && DetailField::query()->whereIn('id', $asked)->where('scope', QuestionScope::Stone)->exists()) {
                $validator->errors()->add('questions', 'A service that needs no stones cannot ask a stone-row question.');
            }

            if ($this->boolean('is_application') && $this->boolean('has_applications')) {
                $validator->errors()->add('has_applications', 'An application cannot ask which application.');
            }
        }];
    }
}
