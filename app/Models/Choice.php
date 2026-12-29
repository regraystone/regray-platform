<?php

namespace App\Models;

use App\Enums\ChoiceKind;
use App\Enums\SizeKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A choice the questions pick from, written once, such as Round or "Not sure
 * yet, advise me". With no services it is offered by every service that asks
 * a question listing it.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string|null $description
 * @property int|null $image_file_id
 * @property ChoiceKind|null $kind
 * @property SizeKind|null $size_kind
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon|null $archived_at
 * @property-read Collection<int, Service> $services
 * @property-read File|null $image
 */
#[Fillable(['slug', 'name', 'description', 'image_file_id', 'kind', 'size_kind', 'is_active', 'sort_order', 'archived_at'])]
class Choice extends Model
{
    protected function casts(): array
    {
        return ['kind' => ChoiceKind::class, 'size_kind' => SizeKind::class, 'is_active' => 'boolean', 'archived_at' => 'datetime'];
    }

    /** @return BelongsToMany<Service, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'choice_services');
    }

    /** @return HasMany<DetailFieldOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(DetailFieldOption::class);
    }

    /** @return BelongsTo<File, $this> */
    public function image(): BelongsTo
    {
        return $this->belongsTo(File::class, 'image_file_id');
    }

    /** Whether the service may offer it. */
    public function isOfferedFor(int $serviceId): bool
    {
        return $this->services->isEmpty() || $this->services->contains('id', $serviceId);
    }
}
