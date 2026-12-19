<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * What a client can ask for. An application (`is_application`), such as
 * Flooring, is offered under the services that ask where the stone goes
 * (`has_applications`).
 *
 * @property int $id
 * @property int $service_type_id
 * @property string $slug
 * @property string $name
 * @property string $description
 * @property bool $requires_stones
 * @property bool $is_application
 * @property bool $has_applications
 * @property bool $is_active
 * @property-read ServiceType $serviceType
 * @property-read Collection<int, DetailField> $questions
 */
#[Fillable(['service_type_id', 'slug', 'name', 'description', 'requires_stones', 'is_application', 'has_applications', 'sort_order', 'is_active'])]
class Service extends Model
{
    protected function casts(): array
    {
        return ['requires_stones' => 'boolean', 'is_application' => 'boolean', 'has_applications' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<ServiceType, $this> */
    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }

    /**
     * What it asks about a project. An application asks its own.
     *
     * @return BelongsToMany<DetailField, $this>
     */
    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(DetailField::class, 'service_detail_fields')->withPivot('is_required', 'sort_order')->orderByPivot('sort_order');
    }
}
