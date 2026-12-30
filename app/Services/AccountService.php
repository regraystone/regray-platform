<?php

namespace App\Services;

use App\Models\EmailPreference;
use App\Models\FailedSignIn;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * What users do to their own account: the email switch, deactivating it,
 * taking it back, and its deletion once nobody did.
 */
class AccountService
{
    /** How long a deactivated account can be taken back. */
    public const int RECOVERY_DAYS = 30;

    public function __construct(private readonly AuditLogger $audit) {}

    public function switchEmail(User $user, bool $on): void
    {
        DB::transaction(function () use ($user, $on): void {
            $was = $user->wantsEmail();
            $preference = $user->emailPreferences()->create([
                'is_on' => $on,
                'source' => EmailPreference::SOURCE_SETTINGS,
                'ip_address' => Request::ip(),
                'changed_at' => Date::now(),
            ]);

            $this->audit->record($user, 'account.email_switch_changed', $preference, ['is_on' => [$was, $on]]);
        });
    }

    /** @return string|null Why the account stays open, or null once it is deactivated. */
    public function deactivate(User $user): ?string
    {
        return DB::transaction(function () use ($user): ?string {
            // Locked, so no lead or inquiry is opened between the check and the change.
            $user->client()->lockForUpdate()->first();
            $refusal = $user->closingRefusal();

            if ($refusal !== null) {
                return $refusal;
            }

            $user->profile()->updateOrCreate([], [
                'deactivated_at' => Date::now(),
                'delete_after' => Date::now()->addDays(self::RECOVERY_DAYS),
            ]);
            $user->forceFill(['remember_token' => null])->save();
            $this->signOutEverywhere($user);
            $this->audit->record($user, 'account.deactivated', $user);

            return null;
        });
    }

    /** Does nothing for an account that an administrator deactivated or that is already deleted. */
    public function reactivate(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $taken = $user->profile()->whereNotNull('delete_after')->update(['deactivated_at' => null, 'delete_after' => null]);

            if ($taken === 1) {
                $this->audit->record($user, 'account.reactivated', $user);
            }
        });
    }

    /** Deletes the accounts nobody took back in time, and returns how many. */
    public function deleteDue(): int
    {
        $deleted = 0;

        foreach (UserProfile::query()->where('delete_after', '<=', Date::now())->pluck('user_id') as $id) {
            try {
                $deleted += (int) $this->delete($id);
            } catch (Throwable $exception) {
                // One that fails is tried again next time, and does not hold up the rest.
                report($exception);
            }
        }

        return $deleted;
    }

    /**
     * The Terms a user agreed to and their changes of the email switch are never
     * deleted and need their user, so the row stays, with everything that says
     * who it was erased.
     */
    private function delete(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            // Locked and checked again, since they may have just taken it back.
            $profile = UserProfile::query()->where('user_id', $id)->where('delete_after', '<=', Date::now())->lockForUpdate()->first();

            if ($profile === null) {
                return false;
            }

            $user = $profile->user;
            $client = $user->client()->lockForUpdate()->first();

            // Marketing may have opened a lead meanwhile. Then it stays deactivated.
            if ($user->closingRefusal() !== null) {
                return false;
            }

            // Its phone numbers, emails and opening points go with it. Points of an inquiry are kept, and so is their client.
            $client?->loyaltyEntries()->delete();
            $client?->delete();
            $user->socialAccounts()->delete();
            $user->notifications()->delete();
            $profile->update(['phone' => null, 'photo_file_id' => null, 'delete_after' => null]);
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            // Kept as it was typed, so in any letter case.
            FailedSignIn::query()->where('user_id', $user->id)->orWhereRaw('lower(email) = ?', [Str::lower($user->email)])->delete();
            $this->signOutEverywhere($user);

            $user->forceFill([
                'name' => 'Deleted account',
                'email' => "deleted-{$user->id}@deleted.invalid",
                'email_verified_at' => null,
                'password' => Str::password(64),
                'remember_token' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])->save();

            $this->audit->record(null, 'account.deleted', $user);

            return true;
        });
    }

    /** shortcut: only for sessions in the database, change it with SESSION_DRIVER. */
    private function signOutEverywhere(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }
}
