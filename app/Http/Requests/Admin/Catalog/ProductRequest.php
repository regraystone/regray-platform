<?php

namespace App\Http\Requests\Admin\Catalog;

use App\Catalog\Offered;
use App\Enums\ProductType;
use App\Enums\QuotationUnit;
use App\Models\Product;
use App\Services\Catalog\CatalogFiles;
use App\Services\Catalog\ProductCatalog;
use App\Services\PriceList;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** A stone or a piece of furniture made by Regray, changed in its window. New ones are added as stock. */
class ProductRequest extends CatalogRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Product $product */
        $product = $this->route('product');
        $isStone = $product->type === ProductType::Stone;
        $isFurniture = $product->type === ProductType::Furniture;
        // Returned furniture has no brand.
        $needsBrand = $isStone || $product->brand_id !== null;
        $sizes = $product->variants()->get(['size_id', 'thickness_id']);

        return [
            'name' => ['required', 'string', 'max:150', function (string $attribute, mixed $value, Closure $fail) use ($product): void {
                if (is_string($value) && mb_strtolower(trim($value)) !== mb_strtolower($product->name) && ProductCatalog::namesakes($product, $value)->exists()) {
                    $fail('Another '.($product->type === ProductType::Stone ? 'stone' : 'piece of furniture').' already has this name, maybe an archived one.');
                }
            }],
            'brand_id' => [$needsBrand ? 'required' : 'nullable', 'integer', Offered::rule('brands', [$product->brand_id])],
            'description' => ['nullable', 'string', 'max:5000'],
            'stone_type_id' => [Rule::requiredIf($isStone), 'nullable', 'integer', Offered::rule('stone_types', [$product->stone?->stone_type_id])],
            'origin' => [Rule::requiredIf($isStone), 'nullable', 'string', 'max:255'],
            'size_note' => ['nullable', 'string', 'max:100'],
            'variants' => ['nullable', 'array', 'max:30'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.size_id' => ['nullable', 'integer', Offered::rule('sizes', $sizes->pluck('size_id')->all())],
            'variants.*.thickness_id' => ['nullable', 'integer', Offered::rule('thicknesses', $sizes->pluck('thickness_id')->all()), 'required_with:variants.*.size_id'],
            'variants.*.price' => PriceList::PRICE_RULES,
            'variants.*.unit' => ['nullable', 'required_with:variants.*.price', Rule::enum(QuotationUnit::class)],
            'price' => PriceList::PRICE_RULES,
            'unit' => ['nullable', 'required_with:price', Rule::enum(QuotationUnit::class)],
            'furniture_type_id' => [Rule::requiredIf($isFurniture), 'nullable', 'integer', Offered::rule('furniture_types', [$product->furniture?->furniture_type_id])],
            'table_shape_option_id' => ['nullable', 'integer', Rule::in([...ProductCatalog::shapes()->keys(), ...array_filter([$product->furniture?->table_shape_option_id])])],
            'table_base_design_option_id' => ['nullable', 'integer', Rule::in([...ProductCatalog::baseDesigns()->keys(), ...array_filter([$product->furniture?->table_base_design_option_id])])],
            ...CatalogFiles::photoRules(ProductCatalog::MOST_PHOTOS),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter the product’s name.',
            'brand_id.required' => 'Choose its brand.',
            'stone_type_id.required' => 'Choose its stone type.',
            'origin.required' => 'Enter where the stone is from.',
            'furniture_type_id.required' => 'Choose its furniture type.',
            'photos.required_without' => 'Add at least 1 photo.',
            'variants.*.thickness_id.required_with' => 'Choose the thickness of this size.',
            'variants.*.unit.required_with' => 'Choose what the price is per.',
            'unit.required_with' => 'Choose what the price is per.',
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
}
