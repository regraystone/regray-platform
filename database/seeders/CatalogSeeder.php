<?php

namespace Database\Seeders;

use App\Enums\ProductType;
use App\Enums\SocialPlatform;
use App\Models\Application;
use App\Models\Brand;
use App\Models\CareTip;
use App\Models\EdgeProfile;
use App\Models\File;
use App\Models\Finish;
use App\Models\FinishedProject;
use App\Models\FurnitureType;
use App\Models\Product;
use App\Models\ProjectCategory;
use App\Models\Size;
use App\Models\StoneType;
use App\Models\Thickness;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The catalog kept from Regray: brands, stone types and their options,
 * stones, furniture and the finished projects on the website. The data lives
 * in database/seeders/data/catalog/, and the photos it names are committed
 * under storage/app/public/. Running it again updates the rows in place.
 */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->brands();
            $this->stoneTypes();
            $this->furnitureTypes();
            $this->stones();
            $this->furniture();
            $this->finishedProjects();
        });
    }

    private function brands(): void
    {
        foreach ($this->data('brands') as $order => $data) {
            $brand = Brand::query()->updateOrCreate(['slug' => $data['slug']], [
                'name' => $data['name'],
                'tagline' => $data['tagline'],
                'description' => $data['description'],
                'website_url' => $data['website_url'],
                'logo_file_id' => self::file($data['logo'])->id,
                'cover_file_id' => $data['cover'] ? self::file($data['cover'])->id : null,
                'is_active' => true,
                'sort_order' => $order + 1,
            ]);

            $brand->facts()->delete();
            $brand->makes()->delete();
            $brand->socials()->delete();

            foreach ($data['facts'] as $i => $fact) {
                $brand->facts()->create([...$fact, 'sort_order' => $i]);
            }

            foreach ($data['makes'] as $i => $name) {
                $brand->makes()->create(['name' => $name, 'sort_order' => $i]);
            }

            foreach ($data['socials'] as $i => $social) {
                $brand->socials()->create([
                    'platform' => SocialPlatform::from($social['platform']),
                    'url' => $social['url'],
                    'sort_order' => $i,
                ]);
            }
        }
    }

    private function stoneTypes(): void
    {
        foreach (['finishes' => Finish::class, 'edge_profiles' => EdgeProfile::class] as $file => $model) {
            foreach ($this->data($file) as $order => $data) {
                $model::query()->updateOrCreate(['name' => $data['name']], [
                    'description' => $data['description'],
                    'image_file_id' => $data['image'] ? self::file($data['image'])->id : null,
                    'is_advisory' => $data['is_advisory'],
                    'is_active' => true,
                    'sort_order' => $order + 1,
                ]);
            }
        }

        foreach ($this->data('stone_types') as $order => $data) {
            $type = StoneType::query()->updateOrCreate(['slug' => $data['slug']], [
                'name' => $data['name'],
                'description' => $data['description'],
                'image_file_id' => $data['image'] ? self::file($data['image'])->id : null,
                'is_backlit' => $data['is_backlit'],
                'is_active' => true,
                'sort_order' => $order + 1,
            ]);

            $ordered = fn (array $ids): array => collect($ids)
                ->values()
                ->mapWithKeys(fn (int $id, int $i): array => [$id => ['sort_order' => $i]])
                ->all();

            $type->finishes()->sync($ordered(array_map(
                fn (string $name): int => Finish::query()->where('name', $name)->firstOrFail()->id,
                $data['finishes'],
            )));
            $type->edgeProfiles()->sync($ordered(array_map(
                fn (string $name): int => EdgeProfile::query()->where('name', $name)->firstOrFail()->id,
                $data['edge_profiles'],
            )));
            $type->applications()->sync($ordered(array_map(
                fn (string $name): int => Application::query()->firstOrCreate(['name' => $name])->id,
                $data['applications'],
            )));
            $type->careTips()->sync($ordered(array_map(
                fn (string $tip): int => CareTip::query()->firstOrCreate(['tip' => $tip])->id,
                $data['care_tips'],
            )));
        }
    }

    private function furnitureTypes(): void
    {
        foreach ($this->data('furniture_types') as $order => $data) {
            FurnitureType::query()->updateOrCreate(['slug' => $data['slug']], [
                'name' => $data['name'],
                'sort_order' => $order + 1,
            ]);
        }
    }

    private function stones(): void
    {
        foreach ($this->data('stones') as $order => $data) {
            $product = $this->product(ProductType::Stone, $data, $order);

            $product->stone()->updateOrCreate([], [
                'stone_type_id' => StoneType::query()->where('slug', $data['type'])->firstOrFail()->id,
                'origin' => $data['origin'],
                'size_note' => $data['size_note'],
            ]);

            $product->variants()->delete();

            foreach ($data['variants'] as $position => [$size, $thickness]) {
                $product->variants()->create([
                    'size_id' => $size === null ? null : Size::query()->firstOrCreate([
                        'width' => $size[0], 'length' => $size[1], 'unit' => $size[2],
                    ])->id,
                    'thickness_id' => Thickness::query()->firstOrCreate([
                        'value' => $thickness[0], 'unit' => $thickness[1],
                    ])->id,
                    'position' => $position,
                ]);
            }
        }
    }

    private function furniture(): void
    {
        foreach ($this->data('furniture') as $order => $data) {
            $product = $this->product(ProductType::Furniture, $data, $order);

            $product->furniture()->updateOrCreate([], [
                'furniture_type_id' => FurnitureType::query()->where('slug', $data['type'])->firstOrFail()->id,
                'is_finished' => $data['is_finished'],
            ]);
        }
    }

    private function finishedProjects(): void
    {
        foreach ($this->data('project_categories') as $order => $data) {
            ProjectCategory::query()->updateOrCreate(['slug' => $data['slug']], [
                'name' => $data['name'],
                'image_file_id' => $data['image'] ? self::file($data['image'])->id : null,
                'sort_order' => $order,
            ]);
        }

        // Newest first in the data, so the first is published last and shows first.
        $projects = array_reverse($this->data('finished_projects'));

        foreach ($projects as $i => $data) {
            $project = FinishedProject::query()->updateOrCreate(['slug' => $data['slug']], [
                'name' => $data['name'],
                'headline' => $data['headline'],
                'completed_year' => $data['year'],
                'location' => $data['location'],
                'overview' => $data['overview'],
                'cover_file_id' => self::file($data['cover'])->id,
                'published_at' => now()->startOfDay()->subDays(count($projects) - $i),
            ]);

            $project->images()->delete();

            foreach ($data['images'] as $position => $path) {
                $project->images()->create(['file_id' => self::file($path)->id, 'position' => $position]);
            }

            $project->categories()->sync(
                ProjectCategory::query()->whereIn('slug', $data['categories'])->pluck('id'),
            );
            $project->products()->sync(
                Product::query()->whereIn('slug', $data['stones'])->pluck('id'),
            );
        }
    }

    /**
     * Create or update a stone or piece of furniture, with its photos in order.
     *
     * @param  array<string, mixed>  $data
     */
    private function product(ProductType $type, array $data, int $order): Product
    {
        $product = Product::query()->updateOrCreate(['slug' => $data['slug']], [
            'brand_id' => Brand::query()->where('slug', $data['brand'])->firstOrFail()->id,
            'type' => $type,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_active' => true,
            'sort_order' => $order,
        ]);

        $product->images()->delete();
        $product->specs()->delete();

        foreach ($data['images'] as $position => $path) {
            $product->images()->create(['file_id' => self::file($path)->id, 'position' => $position]);
        }

        foreach ($data['specs'] ?? [] as $position => $spec) {
            $product->specs()->create([...$spec, 'position' => $position]);
        }

        return $product;
    }

    /** The file row of a committed catalog photo on the public disk. */
    public static function file(string $path): File
    {
        $disk = Storage::disk('public');

        if (! $disk->exists($path)) {
            throw new RuntimeException("The catalog photo storage/app/public/{$path} is missing.");
        }

        return File::query()->firstOrCreate(['path' => $path], [
            'disk' => 'public',
            'original_name' => basename($path),
            'mime_type' => $disk->mimeType($path) ?: 'application/octet-stream',
            'size_bytes' => $disk->size($path),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function data(string $name): array
    {
        return require database_path("seeders/data/catalog/{$name}.php");
    }
}
