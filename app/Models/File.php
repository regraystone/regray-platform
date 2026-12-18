<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * A stored file. Every file is stored once, and other tables point to it.
 *
 * @property int $id
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property int|null $uploaded_by
 */
#[Fillable(['disk', 'path', 'original_name', 'mime_type', 'size_bytes', 'uploaded_by'])]
class File extends Model
{
    /**
     * The address to show the file at. Only files on the public disk (the
     * catalog photos) have one; private files open through expiring links.
     */
    public function url(): string
    {
        return Storage::disk($this->disk)->url($this->path);
    }
}
