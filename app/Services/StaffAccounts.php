<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\ActionBlocked;
use App\Models\EmailPreference;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The Administrator's staff accounts. A new account and a reset password are
 * temporary, so their user chooses their own first. A deactivated account
 * loses access at once and keeps its history; it is never deleted.
 */
class StaffAccounts
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array{name: string, email: string, phone: string|null, role: Role, password: string}  $details */
    public function create(User $by, array $details): User
    {
        return DB::transaction(function () use ($by, $details): User {
            $user = User::create([
                'name' => $details['name'],
                'email' => $details['email'],
                'password' => $details['password'],
            ]);
            $user->assignRole($details['role']->value);
            $user->profile()->create([
                'phone' => $details['phone'] === null ? null : PhoneNumber::normalize($details['phone']),
                'must_change_password' => true,
            ]);
            // Staff hear of their work by email until they turn it off.
            $user->emailPreferences()->create([
                'is_on' => true,
                'source' => EmailPreference::SOURCE_REGISTRATION,
                'changed_at' => Date::now(),
            ]);

            $this->audit->record($by, 'account.created', $user, [
                'name' => [null, $user->name],
                'email' => [null, $user->email],
                'role' => [null, $details['role']->value],
            ]);

            return $user;
        });
    }

    /** @param  array{name: string, email: string, phone: string|null, role: Role}  $details */
    public function update(User $by, User $user, array $details): void
    {
        DB::transaction(function () use ($by, $user, $details): void {
            $role = $this->roleOf($user);

            if ($role === Role::Administrator && $details['role'] !== Role::Administrator) {
                $this->keepAnAdministrator($user, 'You cannot change the role of the last active Administrator.');
            }

            $phone = $details['phone'] === null ? null : PhoneNumber::normalize($details['phone']);
            $changes = array_filter([
                'name' => [$user->name, $details['name']],
                'email' => [$user->email, $details['email']],
                'phone' => [$user->profile?->phone, $phone],
                'role' => [$role?->value, $details['role']->value],
            ], fn (array $pair): bool => $pair[0] !== $pair[1]);

            if ($changes === []) {
                return;
            }

            $emailChanged = isset($changes['email']);
            $user->forceFill([
                'name' => $details['name'],
                'email' => $details['email'],
                // A new address is checked again before email goes to it.
                ...($emailChanged ? ['email_verified_at' => null] : []),
            ])->save();
            $user->profile()->updateOrCreate([], ['phone' => $phone]);

            if (isset($changes['role'])) {
                $user->syncRoles([$details['role']->value]);
            }

            $this->audit->record($by, 'account.updated', $user, $changes);
        });
    }

    /** Gives a new temporary password, which they must change when they next sign in. */
    public function resetPassword(User $by, User $user, string $password): void
    {
        DB::transaction(function () use ($by, $user, $password): void {
            $user->forceFill(['password' => $password, 'remember_token' => null])->save();
            $user->profile()->updateOrCreate([], ['must_change_password' => true]);
            $this->signOutEverywhere($user);
            $this->audit->record($by, 'account.password_reset', $user);
        });
    }

    public function deactivate(User $by, User $user, ?string $reason): void
    {
        DB::transaction(function () use ($by, $user, $reason): void {
            if ($user->is($by)) {
                throw new ActionBlocked('You cannot deactivate your own account. Another Administrator can.');
            }

            if ($this->roleOf($user) === Role::Administrator) {
                $this->keepAnAdministrator($user, 'You cannot deactivate the last active Administrator.');
            }

            if ($user->profile?->deactivated_at !== null) {
                return;
            }

            // Not set to be deleted: only a client closing their own account is.
            $user->profile()->updateOrCreate([], ['deactivated_at' => Date::now(), 'delete_after' => null]);
            $user->forceFill(['remember_token' => null])->save();
            $this->signOutEverywhere($user);
            $this->audit->record($by, 'account.deactivated', $user, [], $reason);
        });
    }

    public function reactivate(User $by, User $user): void
    {
        DB::transaction(function () use ($by, $user): void {
            if ($user->profile?->deactivated_at === null) {
                return;
            }

            $user->profile->update(['deactivated_at' => null, 'delete_after' => null]);
            $this->audit->record($by, 'account.reactivated', $user);
        });
    }

    public function roleOf(User $user): ?Role
    {
        return Role::tryFrom((string) $user->getRoleNames()->first());
    }

    /** Someone must always be able to manage the system. */
    private function keepAnAdministrator(User $user, string $message): void
    {
        // Locked, so two Administrators cannot deactivate each other at once.
        $others = User::role(Role::Administrator->value)->active()->whereKeyNot($user->id)->lockForUpdate()->get(['users.id']);

        if ($others->isEmpty()) {
            throw new ActionBlocked($message);
        }
    }

    private function signOutEverywhere(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }
}
