<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A supply the installers need for a project, such as adhesive or a wet saw.
 * Internal: it never changes the quotation or the total. One removed after it
 * was released stays with a quantity of 0, since its stock record points to it.
 *
 * @property int $id
 * @property int $inquiry_project_id
 * @property int $product_id
 * @property string $quantity
 * @property string|null $came_back What came back after its release and is not asked for again.
 * @property int $added_by
 * @property Carbon $created_at
 * @property-read InquiryProject $project
 * @property-read Product $product
 * @property-read User $addedBy
 */
#[Fillable(['inquiry_project_id', 'product_id', 'quantity', 'came_back', 'added_by', 'created_at'])]
class ProjectSupply extends Model
{
    public const null UPDATED_AT = null;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'came_back' => 'decimal:2'];
    }

    public function isNeeded(): bool
    {
        return (float) $this->quantity > 0;
    }

    /** How much of it has to be with the project: a tool that came back after its release does not go out again. */
    public function stillNeeded(): float
    {
        return max(0, round((float) $this->quantity - (float) $this->came_back, 2));
    }

    /** @return BelongsTo<InquiryProject, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(InquiryProject::class, 'inquiry_project_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<User, $this> */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
