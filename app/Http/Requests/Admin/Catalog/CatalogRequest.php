<?php

namespace App\Http\Requests\Admin\Catalog;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** A save on a Catalog administration page, which only someone who manages the catalog can make. */
abstract class CatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CatalogManage->value) ?? false;
    }

    /** Who saves it. */
    public function by(): User
    {
        $user = $this->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** The picture sent as this field, if any. */
    public function upload(string $key): ?UploadedFile
    {
        $file = $this->file($key);

        return $file instanceof UploadedFile ? $file : null;
    }
}
