<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;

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
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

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
