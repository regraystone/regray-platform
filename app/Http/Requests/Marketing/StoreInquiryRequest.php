<?php

namespace App\Http\Requests\Marketing;

use App\Enums\DeliveryMethod;
use App\Enums\LeadSource;
use App\Enums\PropertyType;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Service;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** One to five projects at one site, for a client whose lead the user owns. */
class StoreInquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $lead = $this->client()->lead;

        return $lead !== null && $this->user()->can('createInquiry', $lead);
    }

    public function client(): Client
    {
        return Client::query()->with(['lead.owner', 'user'])->findOrFail($this->integer('client_id'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $delivery = Rule::requiredIf($this->input('delivery_method') === DeliveryMethod::Delivery->value);

        return [
            'client_id' => ['required', 'integer'],
            'source' => ['required', Rule::enum(LeadSource::class)],
            'property_type' => ['required', Rule::enum(PropertyType::class)],
            'delivery_method' => ['required', Rule::enum(DeliveryMethod::class)],
            'target_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.LocalTime::now()->format('Y-m-d')],

            'address' => [$delivery, 'nullable', 'array:barangay_code,postal_code,house_number,street,landmark,latitude,longitude,contact_name,contact_phone'],
            'address.barangay_code' => [$delivery, 'nullable', Rule::exists('ph_barangays', 'code')],
            'address.postal_code' => ['nullable', 'digits:4'],
            'address.house_number' => ['nullable', 'string', 'max:100'],
            'address.street' => [$delivery, 'nullable', 'string', 'max:150'],
            'address.landmark' => ['nullable', 'string', 'max:255'],
            'address.latitude' => ['nullable', 'numeric', 'between:4,22'],
            'address.longitude' => ['nullable', 'numeric', 'between:116,127'],
            'address.contact_name' => ['nullable', 'string', 'max:255'],
            'address.contact_phone' => ['nullable', 'string', 'max:20'],

            'projects' => ['required', 'array', 'min:1', 'max:'.Inquiry::MAX_PROJECTS],
            'projects.*.name' => ['required', 'string', 'max:150'],
            'projects.*.service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('is_active', true)],
            'projects.*.application_id' => ['nullable', 'integer', Rule::exists('services', 'id')->where('is_active', true)->where('is_application', true)],
            'projects.*.wants_stone_advice' => ['boolean'],
            'projects.*.notes' => ['nullable', 'string', 'max:2000'],
            'projects.*.brand_ids' => ['array'],
            'projects.*.brand_ids.*' => ['integer', 'distinct', Rule::exists('brands', 'id')],
            'projects.*.items' => ['array', 'max:20'],
            'projects.*.items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('is_active', true)->whereIn('type', ['stone', 'furniture'])],
            'projects.*.items.*.finish_id' => ['nullable', 'integer', Rule::exists('finishes', 'id')],
            'projects.*.items.*.edge_profile_id' => ['nullable', 'integer', Rule::exists('edge_profiles', 'id')],
            'projects.*.items.*.width' => ['nullable', 'numeric', 'gt:0', 'max:99999'],
            'projects.*.items.*.length' => ['nullable', 'numeric', 'gt:0', 'max:99999'],
            'projects.*.items.*.thickness' => ['nullable', 'numeric', 'gt:0', 'max:999'],
            'projects.*.items.*.quantity' => ['required', 'integer', 'min:1', 'max:9999'],
            'projects.*.files' => ['array', 'max:'.PrivateFiles::MAX_FILES],
            'projects.*.files.*' => PrivateFiles::RULES,
        ];
    }

    /**
     * What a project needs depends on its service.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $projects = $this->input('projects');

            if (! is_array($projects)) {
                return;
            }

            /** @var Collection<int, Service> $services */
            $services = Service::query()->whereIn('id', array_filter(array_column($projects, 'service_id'), 'is_numeric'))->get()->keyBy('id');

            foreach ($projects as $index => $project) {
                $service = $services->get((int) ($project['service_id'] ?? 0));

                if ($service === null) {
                    continue;
                }

                if ($service->has_applications && blank($project['application_id'] ?? null)) {
                    $validator->errors()->add("projects.{$index}.application_id", 'Pick where the stone goes.');
                }

                if ($service->requires_stones && empty($project['items']) && ! filter_var($project['wants_stone_advice'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $validator->errors()->add("projects.{$index}.items", 'Add a stone or furniture, or ask Regray to recommend one.');
                }
            }
        }];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'address.barangay_code' => 'barangay',
            'address.street' => 'street',
            'address.postal_code' => 'postal code',
            'projects.*.name' => 'project name',
            'projects.*.service_id' => 'service',
            'projects.*.items.*.product_id' => 'stone or furniture',
            'projects.*.items.*.quantity' => 'quantity',
            'projects.*.items.*.width' => 'width',
            'projects.*.items.*.length' => 'length',
            'projects.*.items.*.thickness' => 'thickness',
            'projects.*.files.*' => 'file',
        ];
    }
}
