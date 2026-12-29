<?php

namespace App\Models;

use App\Enums\Fulfillment;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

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
 * @property Fulfillment $fulfillment
 * @property string|null $delivery_note
 * @property string|null $schedule_note
 * @property int|null $lead_days
 * @property bool $offers_backlit
 * @property bool $asks_property_type
 * @property int|null $image_file_id
 * @property int $sort_order
 * @property bool $is_active
 * @property Carbon|null $archived_at
 * @property-read File|null $image
 * @property-read ServiceType $serviceType
 * @property-read Collection<int, DetailField> $questions
 * @property-read Collection<int, ServiceFeature> $features
 * @property-read Collection<int, StoneType> $stoneTypes
 */
#[Fillable(['service_type_id', 'slug', 'name', 'description', 'image_file_id', 'requires_stones', 'is_application', 'has_applications', 'fulfillment', 'delivery_note', 'schedule_note', 'lead_days', 'offers_backlit', 'asks_property_type', 'sort_order', 'is_active', 'archived_at'])]
class Service extends Model
{
    protected function casts(): array
    {
        return [
            'requires_stones' => 'boolean',
            'is_application' => 'boolean',
            'has_applications' => 'boolean',
            'fulfillment' => Fulfillment::class,
            'offers_backlit' => 'boolean',
            'asks_property_type' => 'boolean',
            'is_active' => 'boolean',
            'archived_at' => 'datetime',
        ];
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

    /**
     * Every price it has had. App\Services\PriceList picks the one in force.
     *
     * @return HasMany<ServicePrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(ServicePrice::class);
    }

    /** @return BelongsTo<File, $this> */
    public function image(): BelongsTo
    {
        return $this->belongsTo(File::class, 'image_file_id');
    }

    /** @return HasMany<ServiceFeature, $this> */
    public function features(): HasMany
    {
        return $this->hasMany(ServiceFeature::class)->orderBy('position');
    }

    /**
     * The stone types it is made from. An application with none is made from
     * its service's.
     *
     * @return BelongsToMany<StoneType, $this>
     */
    public function stoneTypes(): BelongsToMany
    {
        return $this->belongsToMany(StoneType::class, 'service_stone_types');
    }

    /** Whether it is done on site, which always needs the address. */
    public function isInstalled(): bool
    {
        return $this->fulfillment === Fulfillment::Installed;
    }
}
