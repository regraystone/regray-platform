<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Presenters\PublicCatalog;
use App\Models\FinishedProject;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The showroom in Makati: how a visit goes, the finished projects made with
 * the stones on display, and where to find it.
 */
class ShowroomController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('public/showroom', [
            'projects' => FinishedProject::query()->published()->with(PublicCatalog::PROJECT_CARD)->get()
                ->map(PublicCatalog::project(...)),
        ]);
    }
}
