<?php

namespace App\Http\Requests\Admin\Catalog;

use App\Catalog\CatalogNames;
use App\Enums\ProductType;
use App\Models\FinishedProject;
use App\Services\Catalog\CatalogFiles;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** A finished project, added or changed in its drawer. */
class ProjectRequest extends CatalogRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $project = $this->route('project');
        $isNew = ! $project instanceof FinishedProject;

        return [
            'name' => ['required', 'string', 'max:150', function (string $attribute, mixed $value, Closure $fail) use ($project): void {
                if (is_string($value) && CatalogNames::taken(FinishedProject::class, $value, $project instanceof FinishedProject ? $project->id : null)) {
                    $fail('Another project already has this name, maybe an archived one.');
                }
            }],
            'location' => ['required', 'string', 'max:255'],
            'completed_year' => ['required', 'integer', 'min:1950', 'max:'.(now()->year + 1)],
            'overview' => ['required', 'string', 'max:10000'],
            'cover' => [$isNew ? 'required' : 'nullable', ...CatalogFiles::RULES],
            'gallery' => ['nullable', 'array', 'max:30'],
            'gallery.*' => ['integer'],
            'new_gallery' => ['nullable', 'array', 'max:30'],
            'new_gallery.*' => CatalogFiles::RULES,
            'products' => ['nullable', 'array', 'max:50'],
            'products.*' => ['integer', 'distinct', Rule::exists('products', 'id')->whereNull('archived_at')->whereIn('type', [ProductType::Stone->value, ProductType::Furniture->value])],
            'categories' => ['nullable', 'array', 'max:10'],
            'categories.*' => ['integer', 'distinct', 'exists:project_categories,id'],
            'new_categories' => ['nullable', 'array', 'max:5'],
            'new_categories.*' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'is_published' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter the project’s name.',
            'location.required' => 'Enter where it is.',
            'completed_year.required' => 'Enter the year it was finished.',
            'overview.required' => 'Write about the project.',
            'cover.required' => 'Add its cover photo.',
        ];
    }

    /** @return list<UploadedFile> */
    public function newGallery(): array
    {
        return array_values(array_filter((array) $this->file('new_gallery', []), fn (mixed $file): bool => $file instanceof UploadedFile));
    }
}
