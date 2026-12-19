<?php

namespace App\Http\Requests\Staff;

use App\Enums\AnswerType;
use App\Enums\DeliveryMethod;
use App\Enums\PropertyType;
use App\Models\DetailField;
use App\Models\DetailFieldOption;
use App\Models\Inquiry;
use App\Models\Service;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The details of an inquiry: one to five projects at one site. Shared by recording one and editing it. */
abstract class InquiryDetailsRequest extends FormRequest
{
    /** The inquiry being edited, if there is one. */
    protected function inquiry(): ?Inquiry
    {
        return null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $delivery = Rule::requiredIf($this->input('delivery_method') === DeliveryMethod::Delivery->value);
        $today = LocalTime::now()->format('Y-m-d');
        $target = $this->inquiry()?->target_date?->format('Y-m-d');

        return [
            'property_type' => ['required', Rule::enum(PropertyType::class)],
            'delivery_method' => ['required', Rule::enum(DeliveryMethod::class)],
            // A date already on the inquiry can stay, even once it has passed.
            'target_date' => ['nullable', 'date_format:Y-m-d', ...($target !== null && $this->input('target_date') === $target ? [] : ["after_or_equal:{$today}"])],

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
            // Keyed by the question's id.
            'projects.*.answers' => ['array'],
            'projects.*.answers.*.option_id' => ['nullable', 'integer'],
            'projects.*.answers.*.value' => ['nullable', 'string', 'max:500'],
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

            $ids = array_filter([...array_column($projects, 'service_id'), ...array_column($projects, 'application_id')], 'is_numeric');
            $services = Service::query()->whereIn('id', $ids)->with('questions.options')->get()->keyBy('id');

            foreach ($projects as $index => $project) {
                $service = $services->get((int) ($project['service_id'] ?? 0));

                if ($service === null) {
                    continue;
                }

                $application = $service->has_applications ? $services->get((int) ($project['application_id'] ?? 0)) : null;

                if ($service->has_applications && $application === null) {
                    $validator->errors()->add("projects.{$index}.application_id", 'Pick where the stone goes.');
                }

                if ($service->requires_stones && empty($project['items']) && ! filter_var($project['wants_stone_advice'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $validator->errors()->add("projects.{$index}.items", 'Add a stone or furniture, or ask Regray to recommend one.');
                }

                $this->checkAnswers($validator, "projects.{$index}.answers", ($application ?? $service)->questions, $project['answers'] ?? []);
            }
        }];
    }

    /**
     * Keeps only the answers to what the service asks, so a question left over
     * from another service is not saved.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $data = $this->validated();
        $services = Service::query()->with('questions')->get()->keyBy('id');

        foreach ($data['projects'] as &$project) {
            $service = $services->get((int) $project['service_id']);
            $project['application_id'] = $service?->has_applications ? ($project['application_id'] ?? null) : null;
            $asked = ($services->get((int) $project['application_id']) ?? $service)->questions ?? new Collection;
            $project['answers'] = array_intersect_key($project['answers'] ?? [], array_flip($asked->modelKeys()));
        }

        return $data;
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

    /** @param  Collection<int, DetailField>  $questions */
    private function checkAnswers(Validator $validator, string $key, Collection $questions, mixed $answers): void
    {
        foreach ($questions as $question) {
            $answer = is_array($answers) ? ($answers[$question->id] ?? []) : [];
            $value = $answer['value'] ?? null;
            $option = $question->options->first(fn (DetailFieldOption $option): bool => $option->id === (int) ($answer['option_id'] ?? 0));
            $field = "{$key}.{$question->id}";
            $isChoice = $question->answer_type === AnswerType::Choice;

            if ($isChoice ? $option === null : blank($value)) {
                if (filled($answer['option_id'] ?? null) || $question->getRelationValue('pivot')->is_required) {
                    $validator->errors()->add($field, $isChoice ? 'Pick one.' : 'Answer this question.');
                }
            } elseif ($option?->is_custom && blank($value)) {
                $validator->errors()->add($field, 'Describe what they want.');
            } elseif ($question->answer_type === AnswerType::Number && (! is_numeric($value) || $value <= 0)) {
                $validator->errors()->add($field, 'Enter a number.');
            } elseif ($question->answer_type === AnswerType::Boolean && ! in_array($value, ['0', '1'], true)) {
                $validator->errors()->add($field, 'Pick one.');
            }
        }
    }
}
