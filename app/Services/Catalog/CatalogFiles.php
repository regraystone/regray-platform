<?php

namespace App\Services\Catalog;

use App\Models\File;
use App\Models\User;
use App\Services\StockPhotos;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * The catalog's pictures. They go on the public disk, as the website shows
 * them, and a picture that is replaced stays stored.
 */
class CatalogFiles
{
    private const string DISK = 'public';

    /** The rules of one picture. */
    public const array RULES = ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.Settings::FIXED_MB * 1024];

    /**
     * The rules of a form's photos, of which one is the cover.
     *
     * @return array<string, list<mixed>>
     */
    public static function photoRules(int $most): array
    {
        $rules = StockPhotos::rules($most);

        return [
            ...$rules,
            'photos' => ['required_without:keep', ...$rules['photos']],
            'keep' => ['nullable', 'array'],
            'keep.*' => ['integer'],
        ];
    }

    /**
     * The files of the photos a form leaves, the cover first. New ones are stored.
     *
     * @param  Collection<int, int>  $saved  The files of the photos it has now, the cover first.
     * @param  array<string, mixed>  $data  The drawer's checked values.
     * @return non-empty-list<int>
     */
    public function photos(Collection $saved, array $data, int $most, string $folder, User $by): array
    {
        $new = array_values($data['photos'] ?? []);
        $keep = array_values(array_map(intval(...), $data['keep'] ?? []));

        return array_map(
            fn (string $key): int => $key[0] === 'k' ? (int) substr($key, 1) : $this->store($new[(int) substr($key, 1)], $folder, $by)->id,
            StockPhotos::order($saved, $new, $keep, $data['main'] ?? null, $most),
        );
    }

    public function store(UploadedFile $upload, string $folder, ?User $by): File
    {
        $path = $upload->store($folder, self::DISK);

        if ($path === false) {
            throw new RuntimeException('The picture could not be saved.');
        }

        return File::create([
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => $upload->getClientOriginalName(),
            'mime_type' => $upload->getMimeType() ?? 'application/octet-stream',
            'size_bytes' => (int) $upload->getSize(),
            'uploaded_by' => $by?->id,
        ]);
    }
}
