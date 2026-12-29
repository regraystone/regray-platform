<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Presenters\PublicCatalog;
use App\Models\FinishedProject;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Blogs: the finished projects, told as posts.
 */
class BlogController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('public/blogs/index', [
            'posts' => FinishedProject::query()->published()->with(PublicCatalog::PROJECT_CARD)->get()
                ->map(PublicCatalog::project(...)),
        ]);
    }

    public function show(FinishedProject $finishedProject): Response
    {
        abort_unless($finishedProject->published_at?->isPast() && $finishedProject->archived_at === null, 404);

        $more = FinishedProject::query()
            ->published()
            ->whereKeyNot($finishedProject->id)
            ->with(PublicCatalog::PROJECT_CARD)
            ->take(3)
            ->get();

        return Inertia::render('public/blogs/show', [
            'post' => FinishedProjectController::details($finishedProject),
            'more' => $more->map(PublicCatalog::project(...)),
        ]);
    }
}
