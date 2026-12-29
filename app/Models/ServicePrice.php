<?php

namespace App\Models;

use App\Enums\QuotationUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The price of a service, such as installation, from a day on.
 *
 * @property int $id
 * @property int $service_id
 * @property QuotationUnit $unit
 * @property string $price
 * @property Carbon $effective_from
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property-read Service $service
 * @property-read User|null $createdBy
 */
#[Fillable(['service_id', 'unit', 'price', 'effective_from', 'created_by'])]
class ServicePrice extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['unit' => QuotationUnit::class, 'price' => 'decimal:2', 'effective_from' => 'date:Y-m-d'];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
