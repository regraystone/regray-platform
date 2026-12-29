<?php

namespace App\Services\Catalog;

use App\Models\File;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * The catalog's pictures. They go on the public disk, as the website shows
 * them, and a picture that is replaced stays stored.
 */
class CatalogFiles
{
    private const string DISK = 'public';

    /** The rules of one picture. */
    public const array RULES = ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'];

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
