<?php

namespace App\Http\Requests\Admin\Catalog;

use App\Catalog\CatalogList;
use App\Catalog\CatalogListDefinition;
use App\Services\Catalog\CatalogFiles;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Validator;

/** An item of one of the simple lists, added or changed in its drawer. */
class ListItemRequest extends CatalogRequest
{
    /** @return CatalogListDefinition<covariant Model> */
    public function list(): CatalogListDefinition
    {
        return CatalogList::from((string) $this->route('list'))->definition();
    }

    /** The id of the item being changed, or null while one is being added. */
    public function id(): ?int
    {
        $id = $this->route('id');

        return is_numeric($id) ? (int) $id : null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $list = $this->list();

        return [
            ...$list->rulesFor($this->id()),
            ...($list->imageColumn === null ? [] : ['image' => ['nullable', ...CatalogFiles::RULES], 'remove_image' => ['nullable', 'boolean']]),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...$this->list()->messages(), 'image.image' => 'The picture must be a JPG, PNG or WebP.', 'image.max' => 'The picture can be '.Settings::FIXED_MB.' MB at most.'];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->list()->checkFor($validator, $this->id())];
    }
}
