<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Features;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read EmailPreference|null $emailPreference
 * @property-read UserProfile|null $profile
 * @property-read Client|null $client
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'roles', 'permissions', 'emailPreference'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Extra account details, such as a temporary password to replace.
     *
     * @return HasOne<UserProfile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    /**
     * The client record of this user, when they are a client.
     *
     * @return HasOne<Client, $this>
     */
    public function client(): HasOne
    {
        return $this->hasOne(Client::class);
    }

    /**
     * Where they are the sales person or draftsman, past and present.
     *
     * @return HasMany<InquiryStaff, $this>
     */
    public function inquiryAssignments(): HasMany
    {
        return $this->hasMany(InquiryStaff::class);
    }

    public function isStaff(): bool
    {
        return $this->getRoleNames()->reject('client')->isNotEmpty();
    }

    /** Whether they have full control of the system, passing every permission check. */
    public function isAdministrator(): bool
    {
        return $this->hasRole(Role::Administrator->value);
    }

    /**
     * Why the user cannot close their account, or null when they can. Staff
     * accounts are the Administrator's to manage, and a client's records are kept.
     */
    public function closingRefusal(): ?string
    {
        if ($this->isStaff()) {
            return 'Staff accounts are managed by an administrator. Please contact an administrator for assistance.';
        }

        $client = $this->client;

        // A booking always belongs to a lead.
        if ($client !== null && ($client->lead()->exists() || $client->inquiries()->exists() || $client->teamChat()->exists())) {
            return 'Account deactivation is currently unavailable because your account has existing inquiries, bookings or messages associated with it. Please contact our support team for assistance.';
        }

        return null;
    }

    /** The email switch: off for clients until they turn it on, and on for staff until they turn it off. */
    public function wantsEmail(): bool
    {
        return $this->emailPreference->is_on ?? $this->isStaff();
    }

    /**
     * Accounts that are not deactivated.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereDoesntHave('profile', fn (Builder $profile) => $profile->whereNotNull('deactivated_at'));
    }

    /** Whether a role of this user needs two-factor authentication. */
    public function requiresTwoFactor(): bool
    {
        return Features::canManageTwoFactorAuthentication()
            && $this->getRoleNames()->contains(fn (string $role): bool => Role::tryFrom($role)?->requiresTwoFactor() ?? false);
    }

    /** Whether they still have to turn it on. */
    public function mustSetUpTwoFactor(): bool
    {
        return $this->requiresTwoFactor() && ! $this->hasEnabledTwoFactorAuthentication();
    }

    /** Whether the account still has a temporary password to replace. */
    public function mustChangePassword(): bool
    {
        return (bool) $this->profile?->must_change_password;
    }

    /** Whether this user has agreed to this version of the Terms. */
    public function hasAcceptedTerms(LegalDocument $terms): bool
    {
        return $this->termsAcceptances()->where('legal_document_id', $terms->id)->exists();
    }

    /**
     * The outside accounts, such as Google, this user signs in with.
     *
     * @return HasMany<SocialAccount, $this>
     */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /**
     * Every version of the Terms this user agreed to.
     *
     * @return HasMany<TermsAcceptance, $this>
     */
    public function termsAcceptances(): HasMany
    {
        return $this->hasMany(TermsAcceptance::class);
    }

    /**
     * Every change of the email switch.
     *
     * @return HasMany<EmailPreference, $this>
     */
    public function emailPreferences(): HasMany
    {
        return $this->hasMany(EmailPreference::class);
    }

    /**
     * The current setting of the email switch: its latest change.
     *
     * @return HasOne<EmailPreference, $this>
     */
    public function emailPreference(): HasOne
    {
        return $this->hasOne(EmailPreference::class)->latestOfMany('changed_at');
    }
}
