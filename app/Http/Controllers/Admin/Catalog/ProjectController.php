<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Http\Requests\Admin\Catalog\CatalogActionRequest;
use App\Http\Requests\Admin\Catalog\ProjectRequest;
use App\Models\FinishedProject;
use App\Models\FinishedProjectImage;
use App\Models\Product;
use App\Models\ProjectCategory;
use App\Services\Catalog\ProjectCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The website's finished projects, a card each. */
class ProjectController extends CatalogController
{
    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $status = in_array($request->query('status'), ['published', 'draft'], true) ? (string) $request->query('status') : null;

        $projects = FinishedProject::query()->whereNull('archived_at')
            ->when($search !== '', fn (Builder $query) => $query->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%'))
            ->when($status !== null, fn (Builder $query) => $status === 'published' ? $query->whereNotNull('published_at') : $query->whereNull('published_at'))
            ->with(['cover', 'images.file', 'categories', 'products'])
            ->orderByDesc('completed_year')->orderBy('name')
            ->get();

        return Inertia::render('admin/catalog/projects', [
            'filters' => ['q' => $search, 'status' => $status],
            'projects' => $projects->map(fn (FinishedProject $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'slug' => $project->slug,
                'cover' => $project->cover->url(),
                'gallery' => $project->images->map(fn (FinishedProjectImage $image): array => ['id' => $image->id, 'url' => $image->file->url()])->all(),
                'place' => "{$project->location}, {$project->completed_year}",
                'categories' => $project->categories->pluck('name')->implode(', '),
                'published' => $project->published_at !== null,
                'values' => [
                    'name' => $project->name,
                    'location' => $project->location,
                    'completed_year' => (string) $project->completed_year,
                    'overview' => $project->overview,
                    'products' => $project->products->map(fn (Product $product): string => (string) $product->id)->all(),
                    'categories' => $project->categories->map(fn (ProjectCategory $category): string => (string) $category->id)->all(),
                    'is_published' => $project->published_at !== null,
                ],
            ])->values(),
            'choices' => [
                'products' => ProductController::catalog()->where('needs_check', false)->orderBy('name')->get(['id', 'name'])
                    ->map(fn (Product $product): array => ['value' => (string) $product->id, 'label' => $product->name])->all(),
                'categories' => ProjectCategory::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name'])
                    ->map(fn (ProjectCategory $category): array => ['value' => (string) $category->id, 'label' => $category->name])->all(),
            ],
        ]);
    }

    public function store(ProjectRequest $request, ProjectCatalog $projects): RedirectResponse
    {
        $cover = $request->upload('cover');
        abort_if($cover === null, 422);
        $project = $projects->create($request->by(), $request->validated(), $cover, $request->newGallery());

        return self::done("{$project->name} added.");
    }

    public function update(ProjectRequest $request, FinishedProject $project, ProjectCatalog $projects): RedirectResponse
    {
        abort_if($project->archived_at !== null, 404);
        $projects->update($project, $request->by(), $request->validated(), $request->upload('cover'), $request->newGallery());

        return self::done("{$request->validated('name')} saved.");
    }

    public function switch(CatalogActionRequest $request, FinishedProject $project, ProjectCatalog $projects): RedirectResponse
    {
        abort_if($project->archived_at !== null, 404);
        $on = $request->boolean('on');
        $projects->switch($project, $request->by(), $on);

        return self::done($on ? "{$project->name} is published." : "{$project->name} is off the website.");
    }

    public function archive(CatalogActionRequest $request, FinishedProject $project, ProjectCatalog $projects): RedirectResponse
    {
        abort_if($project->archived_at !== null, 404);
        $projects->archive($project, $request->by());

        return self::done("{$project->name} archived.");
    }
}
