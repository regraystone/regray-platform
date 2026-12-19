<?php

namespace App\Models;

use App\Enums\DeliveryMethod;
use App\Enums\InquiryStatus;
use App\Enums\LeadSource;
use App\Enums\PropertyType;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One to five projects at the same site. The status changes only through
 * App\Services\InquiryService, which keeps its history.
 *
 * @property int $id
 * @property string $reference
 * @property int $client_id
 * @property LeadSource $source
 * @property PropertyType|null $property_type
 * @property DeliveryMethod $delivery_method
 * @property Carbon|null $target_date
 * @property InquiryStatus $status
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Client $client
 * @property-read Lead|null $lead
 * @property-read InquiryAddress|null $address
 * @property-read InquiryDecision|null $decision
 * @property-read Conversation|null $conversation
 * @property-read Collection<int, InquiryProject> $projects
 * @property-read Collection<int, InquiryStaff> $staff
 * @property-read Collection<int, InquiryNote> $notes
 * @property-read Collection<int, InquiryStatusHistory> $statusHistory
 */
#[Fillable(['reference', 'client_id', 'source', 'property_type', 'delivery_method', 'target_date', 'status', 'created_by'])]
class Inquiry extends Model
{
    public const int MAX_PROJECTS = 5;

    protected function casts(): array
    {
        return [
            'source' => LeadSource::class,
            'property_type' => PropertyType::class,
            'delivery_method' => DeliveryMethod::class,
            'target_date' => 'date',
            'status' => InquiryStatus::class,
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'client_id', 'client_id');
    }

    /** @return HasOne<InquiryAddress, $this> */
    public function address(): HasOne
    {
        return $this->hasOne(InquiryAddress::class);
    }

    /** @return HasMany<InquiryProject, $this> */
    public function projects(): HasMany
    {
        return $this->hasMany(InquiryProject::class)->orderBy('position');
    }

    /** @return HasMany<InquiryStaff, $this> */
    public function staff(): HasMany
    {
        return $this->hasMany(InquiryStaff::class)->whereNull('removed_at');
    }

    /** @return HasOne<InquiryDecision, $this> */
    public function decision(): HasOne
    {
        return $this->hasOne(InquiryDecision::class);
    }

    /** @return HasMany<InquiryNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(InquiryNote::class);
    }

    /** @return HasMany<InquiryStatusHistory, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(InquiryStatusHistory::class)->orderBy('changed_at')->orderBy('id');
    }

    /** @return HasOne<Conversation, $this> */
    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class);
    }

    /** The name of the first project, and how many more there are: "Staircase and 1 more". */
    public function title(): string
    {
        $more = $this->projects->count() - 1;

        return ($this->projects->first()->name ?? $this->reference).($more > 0 ? " and {$more} more" : '');
    }

    public function assigned(Role $role): ?User
    {
        return $this->staff->firstWhere('role', $role)?->user;
    }

    /** Waiting for Marketing to mark it qualified or lost. */
    public function awaitsDecision(): bool
    {
        return $this->status === InquiryStatus::Pending && $this->decision === null;
    }

    /**
     * The inquiries a Marketing user may open: those of unclaimed leads and of their own.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereHas('lead', fn (Builder $lead) => $lead
            ->whereNull('owner_id')
            ->orWhere('owner_id', $user->id));
    }
}
