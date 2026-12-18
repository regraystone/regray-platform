<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Presenters\PublicCatalog;
use App\Models\Brand;
use App\Models\FinishedProject;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('public/home', [
            'brands' => Brand::query()->shown()->with('logo', 'cover')->get()
                ->map(PublicCatalog::brand(...)),
            'projects' => FinishedProject::query()->published()->with(PublicCatalog::PROJECT_CARD)->take(6)->get()
                ->map(PublicCatalog::project(...)),
        ]);
    }
}
