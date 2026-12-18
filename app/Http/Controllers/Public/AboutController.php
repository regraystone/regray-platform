<?php

namespace App\Http\Controllers\Public;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\PublicCatalog;
use App\Models\Brand;
use App\Models\FinishedProject;
use App\Models\Product;
use Inertia\Inertia;
use Inertia\Response;

/**
 * About Regray: its story, the brands of the group and its figures.
 */
class AboutController extends Controller
{
    public function __invoke(): Response
    {
        $brands = Brand::query()->shown()->with('logo', 'cover')->get();

        return Inertia::render('public/about', [
            'brands' => $brands->map(PublicCatalog::brand(...)),
            'figures' => [
                'brands' => $brands->count(),
                'stones' => Product::query()->shown()->where('type', ProductType::Stone)->count(),
                'projects' => FinishedProject::query()->published()->count(),
            ],
        ]);
    }
}
