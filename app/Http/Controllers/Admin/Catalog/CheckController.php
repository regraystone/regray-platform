<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Http\Requests\Admin\Catalog\CatalogActionRequest;
use App\Models\Product;
use App\Services\Catalog\ProductCatalog;
use App\Support\Paging;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * New stones and returned furniture that Supply Operations added on the
 * Inventory page. They stay off the website and the inquiry form until the
 * Administrator checks them.
 */
class CheckController extends CatalogController
{
    public function index(): Response
    {
        $rows = Paging::of(ProductController::catalog()->where('needs_check', true)->with(ProductController::WITH)->oldest('id'));

        return Inertia::render('admin/catalog/checks', [
            'paging' => Paging::present($rows),
            'products' => $rows->getCollection()->map(ProductController::row(...))->values(),
            'choices' => ProductController::choices(),
        ]);
    }

    public function check(CatalogActionRequest $request, Product $product, ProductCatalog $products): RedirectResponse
    {
        abort_if($product->archived_at !== null, 404);
        $products->check($product, $request->by());

        return self::done("{$product->name} is checked and on the website.");
    }
}
