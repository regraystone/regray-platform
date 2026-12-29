<?php

namespace App\Http\Requests\Staff;

use App\Models\Inquiry;
use App\Services\PrivateFiles;
use Illuminate\Validation\Validator;

/** New details for an inquiry. Its projects, items and files that stay are named by id. */
class UpdateInquiryRequest extends InquiryDetailsRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('edit', $this->inquiry());
    }

    protected function inquiry(): Inquiry
    {
        $inquiry = $this->route('inquiry');
        assert($inquiry instanceof Inquiry);

        return $inquiry;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            // What the details were when the page opened.
            'version' => ['required', 'string', 'size:64'],
            'projects.*.id' => ['nullable', 'integer'],
            'projects.*.items.*.id' => ['nullable', 'integer'],
            'projects.*.kept_files' => ['array'],
            'projects.*.kept_files.*' => ['integer'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            foreach ((array) $this->input('projects') as $index => $project) {
                $files = count($project['kept_files'] ?? []) + count((array) $this->file("projects.{$index}.files"));

                if ($files > PrivateFiles::maxFiles()) {
                    $validator->errors()->add("projects.{$index}.files", 'A project can have up to '.PrivateFiles::maxFiles().' files.');
                }
            }
        }];
    }
}
