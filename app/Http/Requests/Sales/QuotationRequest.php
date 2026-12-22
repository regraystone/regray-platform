<?php

namespace App\Http\Requests\Sales;

use App\Enums\PaymentStepType;
use App\Enums\QuotationSource;
use App\Enums\QuotationUnit;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Quotation;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** A quotation being saved. A draft may have gaps, but one sent to the owner is complete. */
class QuotationRequest extends FormRequest
{
    private const string MONEY = 'decimal:0,2';

    /** Steps in a payment schedule, the last being what is left. */
    public const int MOST_STEPS = 6;

    public function authorize(): bool
    {
        return $this->user()->can('quote', $this->inquiry());
    }

    private function inquiry(): Inquiry
    {
        $inquiry = $this->route('inquiry');
        assert($inquiry instanceof Inquiry);

        return $inquiry;
    }

    public function isSubmitting(): bool
    {
        return $this->boolean('submit');
    }

    private function isUpload(): bool
    {
        return $this->input('source') === QuotationSource::Upload->value;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $complete = $this->isSubmitting() ? 'required' : 'nullable';
        $project = Rule::exists('inquiry_projects', 'id')->where(fn (Builder $query) => $query->where('inquiry_id', $this->inquiry()->id));

        return [
            'submit' => ['boolean'],
            'source' => ['required', Rule::in([QuotationSource::Form->value, QuotationSource::Upload->value])],
            'letter' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'total' => [$this->isUpload() ? $complete : 'nullable', 'numeric', self::MONEY, 'min:0', 'max:999999999'],

            'items' => ['array', 'max:200'],
            'items.*.inquiry_project_id' => ['required', 'integer', $project],
            'items.*.inquiry_item_id' => ['nullable', 'integer'],
            'items.*.name' => ['required', 'string', 'max:200'],
            'items.*.details' => ['nullable', 'string', 'max:300'],
            'items.*.unit' => ['required', Rule::enum(QuotationUnit::class)],
            'items.*.quantity' => ['required', 'numeric', self::MONEY, 'gt:0', 'max:99999'],
            'items.*.unit_price' => [$this->isUpload() ? 'nullable' : $complete, 'numeric', self::MONEY, 'min:0', 'max:99999999'],
            'items.*.is_preorder' => ['boolean'],
            'items.*.expected_on' => ['nullable', 'date_format:Y-m-d'],

            'discount' => ['nullable', 'numeric', self::MONEY, 'between:0,100'],
            'delivery' => ['nullable', 'numeric', self::MONEY, 'min:0', 'max:99999999'],
            'installation' => ['nullable', 'numeric', self::MONEY, 'min:0', 'max:99999999'],
            'other_fees' => ['array', 'max:10'],
            'other_fees.*.description' => ['required', 'string', 'max:150'],
            'other_fees.*.amount' => ['required', 'numeric', self::MONEY, 'gt:0', 'max:99999999'],

            'payment_steps' => ['required', 'array', 'min:1', 'max:'.self::MOST_STEPS],
            'payment_steps.*.name' => ['required', 'string', 'max:60'],
            'payment_steps.*.value_type' => ['required', Rule::enum(PaymentStepType::class)],
            'payment_steps.*.value' => ['nullable', 'numeric', self::MONEY, 'gt:0', 'max:999999999'],
            'valid_days' => ['required', 'integer', 'between:1,365'],

            'letter_subject' => ['nullable', 'string', 'max:255'],
            'opening_message' => ['nullable', 'string', 'max:2000'],
            'terms' => ['array', 'max:30'],
            'terms.*' => ['required', 'string', 'max:2000'],
            'owner_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $steps = array_values((array) $this->input('payment_steps'));
            $last = count($steps) - 1;

            foreach ($steps as $index => $step) {
                // The last step is what is left, so it has no value of its own.
                if ($index === $last || ! is_array($step)) {
                    continue;
                }

                if (($step['value_type'] ?? null) === PaymentStepType::Percent->value && (float) ($step['value'] ?? 0) >= 100) {
                    $validator->errors()->add("payment_steps.{$index}.value", 'Keep it under 100%, so something is left for the last step.');
                }

                if ($this->isSubmitting() && blank($step['value'] ?? null)) {
                    $validator->errors()->add("payment_steps.{$index}.value", 'Enter how much this step is.');
                }
            }

            if (! $this->isSubmitting() || $validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->isUpload()) {
                $quotation = $this->route('quotation');

                if (! $this->hasFile('letter') && $quotation instanceof Quotation && $quotation->letters()->doesntExist()) {
                    $validator->errors()->add('letter', 'Attach the finished quotation as a PDF.');
                }

                return;
            }

            $items = collect((array) $this->input('items'));

            $this->inquiry()->projects->each(function (InquiryProject $project) use ($items, $validator): void {
                if ($items->where('inquiry_project_id', $project->id)->isEmpty()) {
                    $validator->errors()->add('items', "Add an item to {$project->name}. One quotation covers every project.");
                }
            });

            foreach ($items as $index => $item) {
                if (filter_var($item['is_preorder'] ?? false, FILTER_VALIDATE_BOOLEAN) && blank($item['expected_on'] ?? null)) {
                    $validator->errors()->add("items.{$index}.expected_on", 'Enter when the preorder is expected.');
                }
            }
        }];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'items.*.name' => 'item',
            'items.*.quantity' => 'quantity',
            'items.*.unit_price' => 'unit price',
            'items.*.expected_on' => 'expected date',
            'other_fees.*.description' => 'fee',
            'other_fees.*.amount' => 'amount',
            'payment_steps.*.name' => 'step name',
            'payment_steps.*.value' => 'value',
            'valid_days' => 'days',
            'terms.*' => 'term',
            'letter' => 'file',
        ];
    }
}
