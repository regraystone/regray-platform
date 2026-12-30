<?php

namespace App\Http\Requests\Admin\Catalog;

use App\Catalog\CatalogNames;
use App\Enums\SocialPlatform;
use App\Models\Brand;
use App\Services\Catalog\CatalogFiles;
use Closure;
use Illuminate\Validation\Rule;

/** A brand, added or changed in its drawer. */
class BrandRequest extends CatalogRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $brand = $this->route('brand');
        $isNew = ! $brand instanceof Brand;

        return [
            'name' => ['required', 'string', 'max:150', function (string $attribute, mixed $value, Closure $fail) use ($brand): void {
                if (is_string($value) && CatalogNames::taken(Brand::class, $value, $brand instanceof Brand ? $brand->id : null)) {
                    $fail('Another brand already has this name, maybe an archived one.');
                }
            }],
            'tagline' => ['nullable', 'string', 'max:160'],
            'website_url' => ['nullable', 'url:http,https', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'logo' => [$isNew ? 'required' : 'nullable', ...CatalogFiles::RULES],
            'cover' => ['nullable', ...CatalogFiles::RULES],
            'remove_cover' => ['nullable', 'boolean'],
            'facts' => ['nullable', 'array', 'max:12'],
            'facts.*.label' => ['required', 'string', 'max:40'],
            'facts.*.value' => ['required', 'string', 'max:160'],
            'makes' => ['nullable', 'array', 'max:12'],
            'makes.*' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'socials' => ['nullable', 'array', 'max:6'],
            'socials.*.platform' => ['required', Rule::enum(SocialPlatform::class), 'distinct'],
            'socials.*.url' => ['required', 'url:http,https', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:32000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter the brand’s name.',
            'logo.required' => 'Add the brand’s logo.',
            'website_url.url' => 'Enter the whole address, starting with https://.',
            'facts.*.label.required' => 'Write each fact as Founded: 1967.',
            'facts.*.value.required' => 'Write each fact as Founded: 1967.',
            'makes.*.required' => 'Write what it makes.',
            'makes.*.distinct' => 'This is already listed.',
            'socials.*.platform.required' => 'Use links to Instagram, Facebook, Pinterest, YouTube, TikTok or LinkedIn.',
            'socials.*.platform.distinct' => 'One link for each platform.',
            'socials.*.url.url' => 'Enter the whole link, starting with https://.',
        ];
    }
}
