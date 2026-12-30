<?php

namespace App\Models;

use App\Enums\ContactType;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Every client, with or without an account (`user_id`).
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $full_name
 * @property string|null $company
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property-read User|null $user
 * @property-read Lead|null $lead
 * @property-read Conversation|null $teamChat
 * @property-read Collection<int, ClientContact> $contacts
 * @property-read Collection<int, Inquiry> $inquiries
 */
#[Fillable(['user_id', 'full_name', 'company', 'created_by'])]
class Client extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ClientContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class)->orderBy('id');
    }

    /** @return HasOne<Lead, $this> */
    public function lead(): HasOne
    {
        return $this->hasOne(Lead::class);
    }

    /** @return HasMany<Inquiry, $this> */
    public function inquiries(): HasMany
    {
        return $this->hasMany(Inquiry::class);
    }

    /** @return HasMany<LoyaltyEntry, $this> */
    public function loyaltyEntries(): HasMany
    {
        return $this->hasMany(LoyaltyEntry::class);
    }

    /** @return HasOne<Conversation, $this> */
    public function teamChat(): HasOne
    {
        return $this->hasOne(Conversation::class);
    }

    /**
     * By name, email or phone.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $text): void
    {
        $like = '%'.addcslashes($text, '%_\\').'%';
        // Only what looks like a phone number, or one digit in a name or email would match nearly every phone.
        $phone = preg_match('/^[\d\s()+-]{3,}$/', $text) === 1 ? PhoneNumber::normalize($text) : '';

        $query->where(fn (Builder $any) => $any
            ->where('full_name', 'ilike', $like)
            ->orWhereHas('user', fn (Builder $user) => $user->where('email', 'ilike', $like))
            ->orWhereHas('contacts', fn (Builder $contact) => $contact
                ->where(fn (Builder $email) => $email->where('type', ContactType::Email)->where('value', 'ilike', $like))
                ->when($phone !== '', fn (Builder $any) => $any
                    ->orWhere(fn (Builder $number) => $number->where('type', ContactType::Phone)->where('value', 'like', "%{$phone}%")))));
    }

    /** shortcut: for a client with one phone number, change it when a client can have more. */
    public function savePhone(string $phone): void
    {
        $this->contacts()->updateOrCreate(['type' => ContactType::Phone], ['value' => ClientContact::normalize(ContactType::Phone, $phone)]);
    }

    public function contact(ContactType $type): ?string
    {
        return $this->contacts->firstWhere('type', $type)?->value;
    }
}
