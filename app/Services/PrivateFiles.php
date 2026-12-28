<?php

namespace App\Services;

use App\Models\File;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use RuntimeException;

/** Files clients and staff upload. They are private, and open only through links that expire. */
class PrivateFiles
{
    public const string DISK = 'local';

    public const int LINK_MINUTES = 5;

    /** What may be uploaded: drawings, photos and documents, up to 10 MB each. */
    public const array RULES = ['file', 'mimes:pdf,png,jpg,jpeg', 'max:10240'];

    public const int MAX_FILES = 10;

    /** For one chat message, or the photos of a finished project: 50 MB. */
    public const int MAX_TOTAL_BYTES = 50 * 1024 * 1024;

    public function store(UploadedFile $upload, string $folder, ?User $by): File
    {
        $path = $upload->store($folder, self::DISK);

        if ($path === false) {
            throw new RuntimeException('The file could not be saved.');
        }

        return File::create([
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => $upload->getClientOriginalName(),
            'mime_type' => $upload->getMimeType() ?? 'application/octet-stream',
            'size_bytes' => $upload->getSize(),
            'uploaded_by' => $by?->id,
        ]);
    }

    /** @return array{id: int, name: string, size: string, is_image: bool, url: string} */
    public static function present(File $file): array
    {
        return [
            'id' => $file->id,
            'name' => $file->original_name,
            'size' => $file->size_bytes >= 1_048_576
                ? round($file->size_bytes / 1_048_576, 1).' MB'
                : max(1, (int) round($file->size_bytes / 1024)).' KB',
            'is_image' => str_starts_with($file->mime_type, 'image/'),
            'url' => self::link($file),
        ];
    }

    /** A link that expires. It opens the file in the browser, or saves it. */
    public static function link(File $file, bool $download = false): string
    {
        return URL::temporarySignedRoute('files.show', now()->addMinutes(self::LINK_MINUTES), ['file' => $file->id, ...($download ? ['download' => 1] : [])]);
    }
}
