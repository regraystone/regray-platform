<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A kind of stone, such as Marble. Its finishes, edge profiles, applications
 * and care tips are shown on each of its stones' pages.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $description
 * @property int|null $image_file_id
 * @property bool $is_backlit
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon|null $archived_at
 * @property-read File|null $image
 */
#[Fillable(['slug', 'name', 'description', 'image_file_id', 'is_backlit', 'is_active', 'sort_order', 'archived_at'])]
class StoneType extends Model
{
    protected function casts(): array
    {
        return ['is_backlit' => 'boolean', 'is_active' => 'boolean', 'archived_at' => 'datetime'];
    }

    /** @return BelongsTo<File, $this> */
    public function image(): BelongsTo
    {
        return $this->belongsTo(File::class, 'image_file_id');
    }

    /** @return HasMany<Stone, $this> */
    public function stones(): HasMany
    {
        return $this->hasMany(Stone::class);
    }

    /** @return BelongsToMany<Service, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'service_stone_types');
    }

    /** @return BelongsToMany<Finish, $this> */
    public function finishes(): BelongsToMany
    {
        return $this->belongsToMany(Finish::class)->withPivot('sort_order')->orderByPivot('sort_order');
    }

    /** @return BelongsToMany<EdgeProfile, $this> */
    public function edgeProfiles(): BelongsToMany
    {
        return $this->belongsToMany(EdgeProfile::class)->withPivot('sort_order')->orderByPivot('sort_order');
    }

    /** @return BelongsToMany<Application, $this> */
    public function applications(): BelongsToMany
    {
        return $this->belongsToMany(Application::class)->withPivot('sort_order')->orderByPivot('sort_order');
    }

    /** @return BelongsToMany<CareTip, $this> */
    public function careTips(): BelongsToMany
    {
        return $this->belongsToMany(CareTip::class)->withPivot('sort_order')->orderByPivot('sort_order');
    }
}
