<?php

namespace App\Http\Requests\Admin\Catalog;

use App\Catalog\CatalogNames;
use App\Enums\ProductType;
use App\Models\Product;
use App\Services\Catalog\CatalogFiles;
use App\Services\Catalog\ProductCatalog;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** A stone or a piece of furniture, added or changed in its drawer. */
class ProductRequest extends CatalogRequest
{
    /** The product being changed, or null while one is being added. */
    public function product(): ?Product
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product : null;
    }

    /** What it is: a new one's kind, or the one it already has. */
    public function kind(): ProductType
    {
        return $this->product()->type ?? ProductType::tryFrom($this->string('kind')->toString()) ?? ProductType::Stone;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $product = $this->product();
        $isStone = fn (): bool => $this->kind() === ProductType::Stone;
        $isFurniture = fn (): bool => $this->kind() === ProductType::Furniture;
        // Returned furniture has no brand.
        $needsBrand = $product === null || $product->brand_id !== null || $isStone();

        return [
            'kind' => $product === null ? ['required', Rule::in([ProductType::Stone->value, ProductType::Furniture->value])] : ['nullable'],
            'name' => ['required', 'string', 'max:150', function (string $attribute, mixed $value, Closure $fail) use ($product): void {
                if (is_string($value) && CatalogNames::taken(Product::class, $value, $product?->id)) {
                    $fail('Another product already has this name, maybe an archived one.');
                }
            }],
            'brand_id' => [$needsBrand ? 'required' : 'nullable', 'integer', Rule::exists('brands', 'id')->whereNull('archived_at')],
            'description' => ['nullable', 'string', 'max:5000'],
            'stone_type_id' => [Rule::requiredIf($isStone), 'nullable', 'integer', Rule::exists('stone_types', 'id')->whereNull('archived_at')],
            'origin' => [Rule::requiredIf($isStone), 'nullable', 'string', 'max:255'],
            'size_note' => ['nullable', 'string', 'max:100'],
            'variants' => ['nullable', 'array', 'max:30'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.size_id' => ['nullable', 'integer', 'exists:sizes,id'],
            'variants.*.thickness_id' => ['nullable', 'integer', 'exists:thicknesses,id', 'required_with:variants.*.size_id'],
            'furniture_type_id' => [Rule::requiredIf($isFurniture), 'nullable', 'integer', Rule::exists('furniture_types', 'id')->whereNull('archived_at')],
            'table_shape_option_id' => ['nullable', 'integer', Rule::in(ProductCatalog::shapes()->keys()->all())],
            'table_base_design_option_id' => ['nullable', 'integer', Rule::in(ProductCatalog::baseDesigns()->keys()->all())],
            'thumbnail' => [$product === null ? 'required' : 'nullable', ...CatalogFiles::RULES],
            'gallery' => ['nullable', 'array', 'max:12'],
            'gallery.*' => ['integer'],
            'new_gallery' => ['nullable', 'array', 'max:12'],
            'new_gallery.*' => CatalogFiles::RULES,
            'is_active' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter the product’s name.',
            'kind.required' => 'Choose a stone or furniture.',
            'brand_id.required' => 'Choose its brand.',
            'stone_type_id.required' => 'Choose its stone type.',
            'origin.required' => 'Enter where the stone is from.',
            'furniture_type_id.required' => 'Choose its furniture type.',
            'thumbnail.required' => 'Add its thumbnail.',
            'variants.*.thickness_id.required_with' => 'Choose the thickness of this size.',
            'table_shape_option_id.in' => 'Choose a table shape from the list.',
            'table_base_design_option_id.in' => 'Choose a base design from the list.',
        ];
    }

    /**
     * Each size row once.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $rows = collect((array) $this->input('variants', []))->map(fn (mixed $row): string => is_array($row) ? ($row['size_id'] ?? '').'-'.($row['thickness_id'] ?? '') : '');

            foreach ($rows as $index => $key) {
                if ($rows->search($key) !== $index) {
                    $validator->errors()->add("variants.{$index}.size_id", 'This size is already listed.');
                }
            }
        }];
    }

    /** @return list<UploadedFile> */
    public function newGallery(): array
    {
        return array_values(array_filter((array) $this->file('new_gallery', []), fn (mixed $file): bool => $file instanceof UploadedFile));
    }
}
