<?php

namespace App\Http\Requests\Admin\Catalog;

/** Switching an item on or off, archiving it or checking it. */
class CatalogActionRequest extends CatalogRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['on' => ['sometimes', 'boolean']];
    }
}
