<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Presenters\PublicCatalog;
use App\Models\FinishedProject;
use App\Models\FinishedProjectImage;
use Inertia\Inertia;
use Inertia\Response;

class FinishedProjectController extends Controller
{
    public function __invoke(FinishedProject $finishedProject): Response
    {
        abort_unless($finishedProject->published_at?->isPast() && $finishedProject->archived_at === null, 404);

        return Inertia::render('public/projects/show', [
            'project' => self::details($finishedProject),
        ]);
    }

    /**
     * Everything a project page and a blog post show.
     *
     * @return array<string, mixed>
     */
    public static function details(FinishedProject $project): array
    {
        $project->load([
            'cover',
            'categories',
            'images.file',
            'products' => fn ($query) => $query->shown()->with(PublicCatalog::PRODUCT_CARD),
        ]);

        return [
            ...PublicCatalog::project($project),
            'categories' => $project->categories->pluck('name'),
            'images' => $project->images->map(fn (FinishedProjectImage $image): string => $image->file->url()),
            'stones' => $project->products->map(PublicCatalog::product(...)),
        ];
    }
}
