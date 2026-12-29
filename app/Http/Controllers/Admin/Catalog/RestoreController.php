<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Http\Requests\Admin\Catalog\CatalogActionRequest;
use App\Services\Catalog\CatalogRestore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/** Brings an archived item of any catalog page back. */
class RestoreController extends CatalogController
{
    public function __invoke(CatalogActionRequest $request, string $type, int $id, CatalogRestore $catalog): RedirectResponse
    {
        return self::done(Str::ucfirst($catalog->restore($type, $id, $request->by())).' restored.');
    }
}
