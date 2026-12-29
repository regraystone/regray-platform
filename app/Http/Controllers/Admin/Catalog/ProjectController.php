<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Http\Requests\Admin\Catalog\CatalogActionRequest;
use App\Http\Requests\Admin\Catalog\ProjectRequest;
use App\Models\File;
use App\Models\FinishedProject;
use App\Models\Product;
use App\Models\ProjectCategory;
use App\Queries\ArchivedBy;
use App\Services\Catalog\ProjectCatalog;
use App\Support\LocalTime;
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
        $status = in_array($request->query('status'), ['published', 'draft', 'archived'], true) ? (string) $request->query('status') : null;

        $projects = FinishedProject::query()->whereNull('archived_at', not: $status === 'archived')
            ->when($search !== '', fn (Builder $query) => $query->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%'))
            ->when($status !== null && $status !== 'archived', fn (Builder $query) => $status === 'published' ? $query->whereNotNull('published_at') : $query->whereNull('published_at'))
            ->with(['cover', 'images.file', 'categories', 'products'])
            ->orderByDesc('completed_year')->orderBy('name')
            ->get();
        $archivedBy = ArchivedBy::names(FinishedProject::class, $projects->toBase());

        return Inertia::render('admin/catalog/projects', [
            'filters' => ['q' => $search, 'status' => $status],
            'projects' => $projects->map(fn (FinishedProject $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'slug' => $project->slug,
                'cover' => $project->cover->url(),
                'photos' => $project->photos()->map(fn (File $file): array => ['id' => $file->id, 'url' => $file->url()])->all(),
                'categories' => $project->categories->pluck('name')->implode(', '),
                'published' => $project->published_at !== null,
                'archived' => $project->archived_at === null ? null : LocalTime::from($project->archived_at)->format('M j, Y'),
                'archived_by' => $archivedBy->get($project->id),
                'products' => $project->products->pluck('name')->implode(', '),
                'values' => [
                    'name' => $project->name,
                    'location' => $project->location,
                    'completed_year' => (string) $project->completed_year,
                    'overview' => $project->overview,
                    'products' => $project->products->whereNull('archived_at')->values()->map(fn (Product $product): string => (string) $product->id)->all(),
                    'categories' => $project->categories->map(fn (ProjectCategory $category): string => (string) $category->id)->all(),
                ],
            ])->values(),
            'choices' => [
                'products' => ProductController::catalog()->orderBy('name')->get(['id', 'name'])
                    ->map(fn (Product $product): array => ['value' => (string) $product->id, 'label' => $product->name])->all(),
                'categories' => ProjectCategory::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name'])
                    ->map(fn (ProjectCategory $category): array => ['value' => (string) $category->id, 'label' => $category->name])->all(),
            ],
        ]);
    }

    public function store(ProjectRequest $request, ProjectCatalog $projects): RedirectResponse
    {
        $project = $projects->create($request->by(), $request->validated());

        return self::done("{$project->name} added.");
    }

    public function update(ProjectRequest $request, FinishedProject $project, ProjectCatalog $projects): RedirectResponse
    {
        abort_if($project->archived_at !== null, 404);
        $projects->update($project, $request->by(), $request->validated());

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
