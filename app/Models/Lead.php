<?php

namespace App\Models;

use App\Enums\InquiryDecisionType;
use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Enums\Permission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A client's one lead, and the Marketing user who claimed it.
 *
 * @property int $id
 * @property int $client_id
 * @property int|null $owner_id
 * @property LeadSource $source
 * @property Carbon|null $claimed_at
 * @property Carbon $created_at
 * @property-read Client $client
 * @property-read User|null $owner
 * @property-read Inquiry|null $latestInquiry
 * @property-read Collection<int, Inquiry> $inquiries
 * @property-read Collection<int, ShowroomBooking> $bookings
 * @property-read Collection<int, LeadNote> $notes
 */
#[Fillable(['client_id', 'owner_id', 'source', 'claimed_at'])]
class Lead extends Model
{
    protected function casts(): array
    {
        return ['source' => LeadSource::class, 'claimed_at' => 'datetime'];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<Inquiry, $this> */
    public function inquiries(): HasMany
    {
        return $this->hasMany(Inquiry::class, 'client_id', 'client_id');
    }

    /** @return HasOne<Inquiry, $this> */
    public function latestInquiry(): HasOne
    {
        return $this->hasOne(Inquiry::class, 'client_id', 'client_id')->latestOfMany();
    }

    /** @return HasMany<ShowroomBooking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(ShowroomBooking::class);
    }

    /** @return HasMany<LeadNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(LeadNote::class);
    }

    /** Qualified and lost follow the decision on the latest inquiry. */
    public function status(): LeadStatus
    {
        if ($this->owner_id === null) {
            return LeadStatus::Unclaimed;
        }

        return match ($this->latestInquiry?->decision?->decision) {
            InquiryDecisionType::Qualified => LeadStatus::Qualified,
            InquiryDecisionType::Lost => LeadStatus::Lost,
            null => LeadStatus::Claimed,
        };
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->owner_id === $user->id;
    }

    /** Whether the user works on it: its owner, and on every claimed lead who may move it to another owner. */
    public function isHandledBy(User $user): bool
    {
        return $this->isOwnedBy($user) || ($this->owner_id !== null && $user->can(Permission::LeadsReassign->value));
    }

    /** @param  Builder<self>  $query */
    public function scopeUnclaimed(Builder $query): void
    {
        $query->whereNull('owner_id');
    }

    /** @param  Builder<self>  $query */
    public function scopeOwnedBy(Builder $query, User $user): void
    {
        $query->where('owner_id', $user->id);
    }

    /**
     * The leads isHandledBy() is true for.
     *
     * @param  Builder<self>  $query
     */
    public function scopeHandledBy(Builder $query, User $user): void
    {
        $user->can(Permission::LeadsReassign->value) ? $query->whereNotNull('owner_id') : $query->where('owner_id', $user->id);
    }

    /**
     * Leads with no decision on their latest inquiry, or with no inquiry yet.
     *
     * @param  Builder<self>  $query
     */
    public function scopeUndecided(Builder $query): void
    {
        $query->whereDoesntHave('latestInquiry', fn (Builder $inquiry) => $inquiry->whereHas('decision'));
    }

    /** @param  Builder<self>  $query */
    public function scopeDecided(Builder $query, InquiryDecisionType $decision): void
    {
        $query->whereHas('latestInquiry', fn (Builder $inquiry) => $inquiry
            ->whereHas('decision', fn (Builder $row) => $row->where('decision', $decision)));
    }

    /**
     * By client or inquiry reference.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $text): void
    {
        $like = '%'.addcslashes($text, '%_\\').'%';

        $query->where(fn (Builder $any) => $any
            ->whereHas('client', fn (Builder $client) => $client->where('full_name', 'ilike', $like))
            ->orWhereHas('inquiries', fn (Builder $inquiry) => $inquiry->where('reference', 'ilike', $like)));
    }
}
