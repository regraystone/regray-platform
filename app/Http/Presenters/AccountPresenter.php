<?php

namespace App\Http\Presenters;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\PhoneNumber;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role as RoleModel;

/** Staff accounts for the Administrator's pages. */
class AccountPresenter
{
    /** When they last signed in, from the audit log. */
    public const string LAST_SIGN_IN = "(select max(a.created_at) from audit_logs a where a.user_id = users.id and a.event = 'account.signed_in')";

    /**
     * Each role, with how many permissions it has now.
     *
     * @return list<array{value: string, label: string, can: int}>
     */
    public static function roles(): array
    {
        $given = RoleModel::query()->withCount('permissions')->pluck('permissions_count', 'name');

        return array_map(fn (Role $role): array => [
            'value' => $role->value,
            'label' => $role->label(),
            'can' => $role === Role::Administrator ? count(Permission::cases()) : (int) ($given[$role->value] ?? 0),
        ], Role::cases());
    }

    /**
     * @param  array{inquiries: array<int, int>, leads: array<int, int>, visits: array<int, int>}  $work  What StaffAccounts::openWork() counts.
     * @return array<string, mixed>
     */
    public static function row(User $user, array $work): array
    {
        $lastSignIn = $user->getAttribute('last_sign_in') === null ? null : Carbon::parse($user->getAttribute('last_sign_in'));

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->profile?->phone === null ? '' : PhoneNumber::display($user->profile->phone),
            'role' => self::role($user)?->value,
            'role_label' => self::role($user)?->label(),
            'since' => $user->created_at === null ? null : LocalTime::from($user->created_at)->format('M j, Y'),
            'two_factor' => $user->hasEnabledTwoFactorAuthentication(),
            'last_sign_in' => $lastSignIn === null ? null : LocalTime::from($lastSignIn)->format('M j, Y'),
            'signed_in' => $lastSignIn === null ? null : LocalTime::shortDay($lastSignIn),
            'deactivated' => $user->profile?->deactivated_at !== null,
            'is_me' => $user->is(request()->user()),
            'open' => ['inquiries' => $work['inquiries'][$user->id] ?? 0, 'leads' => $work['leads'][$user->id] ?? 0, 'visits' => $work['visits'][$user->id] ?? 0],
        ];
    }

    public static function role(User $user): ?Role
    {
        return Role::tryFrom((string) $user->getRoleNames()->first());
    }
}
