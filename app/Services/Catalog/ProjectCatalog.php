<?php

namespace App\Services\Catalog;

use App\Catalog\CatalogNames;
use App\Exceptions\ActionBlocked;
use App\Models\FinishedProject;
use App\Models\FinishedProjectImage;
use App\Models\ProjectCategory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** The saves of the website's finished projects, called Showcases in Regray. */
class ProjectCatalog
{
    public function __construct(
        private readonly CatalogAudit $audit,
        private readonly CatalogFiles $files,
    ) {}

    /**
     * @param  array<string, mixed>  $data  The drawer's checked values.
     * @param  list<UploadedFile>  $gallery
     */
    public function create(User $by, array $data, UploadedFile $cover, array $gallery): FinishedProject
    {
        return DB::transaction(function () use ($by, $data, $cover, $gallery): FinishedProject {
            $project = new FinishedProject(['slug' => CatalogNames::freeSlug(FinishedProject::class, (string) $data['name'], 150)]);
            $this->fill($project, $by, $data, $cover, $gallery);
            $this->audit->created($by, $project, self::snapshot($project));

            return $project;
        });
    }

    /**
     * @param  array<string, mixed>  $data  The drawer's checked values.
     * @param  list<UploadedFile>  $gallery
     */
    public function update(FinishedProject $project, User $by, array $data, ?UploadedFile $cover, array $gallery): void
    {
        DB::transaction(function () use ($project, $by, $data, $cover, $gallery): void {
            $project = self::lock($project);
            $before = self::snapshot($project);
            $this->fill($project, $by, $data, $cover, $gallery);
            $this->audit->updated($by, $project, $before, self::snapshot($project));
        });
    }

    /** Publishes it on the website, or takes it off. */
    public function switch(FinishedProject $project, User $by, bool $on): void
    {
        DB::transaction(function () use ($project, $by, $on): void {
            $project = self::lock($project);

            if (($project->published_at !== null) !== $on) {
                $project->update(['published_at' => $on ? now() : null]);
                $this->audit->switched($by, $project, $on);
            }
        });
    }

    /** Nothing else uses a finished project, so it can always be archived. */
    public function archive(FinishedProject $project, User $by): void
    {
        DB::transaction(function () use ($project, $by): void {
            $project = self::lock($project);
            $this->audit->archived($by, $project, $project->name);
            $project->update(['archived_at' => now(), 'published_at' => null]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $gallery
     */
    private function fill(FinishedProject $project, User $by, array $data, ?UploadedFile $cover, array $gallery): void
    {
        $isPublished = (bool) $data['is_published'];
        $project->fill([
            'name' => $data['name'],
            'location' => $data['location'],
            'completed_year' => (int) $data['completed_year'],
            'overview' => $data['overview'],
            'published_at' => $isPublished ? ($project->published_at ?? now()) : null,
        ]);

        if ($cover !== null) {
            $project->cover_file_id = $this->files->store($cover, 'projects', $by)->id;
        }

        $project->save();

        $keep = array_map(intval(...), Arr::wrap($data['gallery'] ?? []));
        $files = [
            ...$project->images()->get()->filter(fn (FinishedProjectImage $image): bool => in_array($image->id, $keep, true))
                ->sortBy(fn (FinishedProjectImage $image): int => (int) array_search($image->id, $keep, true))
                ->pluck('file_id')->all(),
            ...array_map(fn (UploadedFile $file): int => $this->files->store($file, 'projects', $by)->id, $gallery),
        ];
        $project->images()->delete();

        foreach ($files as $position => $file) {
            $project->images()->create(['file_id' => $file, 'position' => $position]);
        }

        $categories = array_map(intval(...), Arr::wrap($data['categories'] ?? []));

        foreach (Arr::wrap($data['new_categories'] ?? []) as $name) {
            $categories[] = $this->category((string) $name);
        }

        $project->categories()->sync(array_unique($categories));
        $project->products()->sync(array_map(intval(...), Arr::wrap($data['products'] ?? [])));
        $project->unsetRelations();
    }

    /** A category by its name, added when there is none yet. */
    private function category(string $name): int
    {
        $found = ProjectCategory::query()->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])->value('id');

        return is_numeric($found) ? (int) $found : ProjectCategory::query()->create([
            'name' => trim($name),
            'slug' => CatalogNames::freeSlug(ProjectCategory::class, $name),
            'sort_order' => (int) ProjectCategory::query()->max('sort_order') + 1,
        ])->id;
    }

    /** @return array<string, mixed> What the audit log compares. */
    private static function snapshot(FinishedProject $project): array
    {
        return [
            'name' => $project->name,
            'location' => $project->location,
            'completed_year' => $project->completed_year,
            'overview' => $project->overview,
            'cover_file_id' => $project->cover_file_id,
            'images' => $project->images()->pluck('file_id')->implode(', '),
            'products' => $project->products()->pluck('name')->implode(', '),
            'categories' => $project->categories()->pluck('name')->implode(', '),
            'is_published' => $project->published_at !== null,
        ];
    }

    private static function lock(FinishedProject $project): FinishedProject
    {
        $locked = FinishedProject::query()->whereNull('archived_at')->lockForUpdate()->find($project->id);

        if ($locked === null) {
            throw new ActionBlocked("{$project->name} is archived.");
        }

        return $locked;
    }
}
