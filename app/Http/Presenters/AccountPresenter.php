<?php

namespace App\Http\Presenters;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\PhoneNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role as RoleModel;

/** Staff accounts for the Administrator's pages. */
class AccountPresenter
{
    /** When they last signed in, from the audit log. */
    public const string LAST_SIGN_IN = "(select max(a.created_at) from audit_logs a where a.user_id = users.id and a.event = 'account.signed_in')";

    /**
     * Each role, with what it may do now, as the Roles page set it.
     *
     * @return list<array{value: string, label: string, can: list<string>}>
     */
    public static function roles(): array
    {
        $given = RoleModel::query()->with('permissions')->get()->keyBy('name');

        return array_values(array_map(fn (Role $role): array => [
            'value' => $role->value,
            'label' => $role->label(),
            'can' => $role === Role::Administrator
                ? ['Everything in the system, with the right to change and approve it']
                : array_values(array_map(
                    fn (Permission $permission): string => $permission->label(),
                    array_filter(Permission::cases(), fn (Permission $permission): bool => $given->get($role->value)?->permissions->contains('name', $permission->value) ?? false),
                )),
        ], Role::cases()));
    }

    /** @return array<string, mixed> */
    public static function row(User $user): array
    {
        $lastSignIn = $user->getAttribute('last_sign_in');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => self::role($user)?->label(),
            'two_factor' => $user->hasEnabledTwoFactorAuthentication(),
            'last_sign_in' => $lastSignIn === null ? null : LocalTime::day(Carbon::parse($lastSignIn)),
            'temporary' => $user->mustChangePassword(),
            'deactivated' => $user->profile?->deactivated_at !== null,
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(User $user): array
    {
        $lastSignIn = AuditLog::query()->where('user_id', $user->id)->where('event', 'account.signed_in')->max('created_at');
        $passwordChanged = AuditLog::query()->where('subject_type', $user->getMorphClass())->where('subject_id', $user->id)
            ->whereIn('event', ['account.password_changed', 'account.password_reset'])->latest('id')->first();
        $deactivation = $user->profile?->deactivated_at === null ? null
            : AuditLog::query()->where('subject_type', $user->getMorphClass())->where('subject_id', $user->id)
                ->where('event', 'account.deactivated')->with('user')->latest('id')->first();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->profile?->phone === null ? '' : PhoneNumber::display($user->profile->phone),
            'role' => self::role($user)?->value,
            'role_label' => self::role($user)?->label(),
            'since' => $user->created_at === null ? null : LocalTime::from($user->created_at)->format('F j, Y'),
            'verified' => $user->email_verified_at !== null,
            'two_factor' => $user->hasEnabledTwoFactorAuthentication(),
            'last_sign_in' => $lastSignIn === null ? null : LocalTime::day(Carbon::parse($lastSignIn)).', '.LocalTime::clock(Carbon::parse($lastSignIn)),
            'password' => match (true) {
                $user->mustChangePassword() => 'Temporary, not changed yet',
                $passwordChanged?->event === 'account.password_changed' => 'Changed '.LocalTime::shortDay($passwordChanged->created_at),
                default => 'Set',
            },
            'deactivated' => $user->profile?->deactivated_at === null ? null : [
                'on' => LocalTime::day($user->profile->deactivated_at),
                'by' => $deactivation?->user?->name,
                'reason' => $deactivation?->reason,
            ],
            'is_me' => $user->is(request()->user()),
        ];
    }

    public static function role(User $user): ?Role
    {
        return Role::tryFrom((string) $user->getRoleNames()->first());
    }

    /**
     * How many active people have each role.
     *
     * @return array<string, int>
     */
    public static function headcounts(): array
    {
        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->whereNotExists(fn ($query) => $query->from('user_profiles')->whereColumn('user_profiles.user_id', 'model_has_roles.model_id')->whereNotNull('deactivated_at'))
            ->groupBy('roles.name')
            ->selectRaw('roles.name, count(*) as people')
            ->pluck('people', 'name')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }
}
