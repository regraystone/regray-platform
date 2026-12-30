<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\Role;
use App\Exceptions\ActionBlocked;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * What a role may do, as the Administrator sets it on the Roles page. The
 * Administrator always has everything, and a fixed permission never moves.
 */
class RolePermissions
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<Permission>  $chosen
     * @return bool Whether anything changed.
     */
    public function set(User $by, Role $role, array $chosen): bool
    {
        if ($role === Role::Administrator) {
            throw new ActionBlocked('The Administrator has every permission. It cannot be changed.');
        }

        return DB::transaction(function () use ($by, $role, $chosen): bool {
            $model = RoleModel::query()->where(['name' => $role->value, 'guard_name' => 'web'])->lockForUpdate()->firstOrFail();
            $before = $model->permissions->pluck('name')->all();

            // A fixed permission keeps what the role has now, whatever was sent.
            $after = array_values(array_map(fn (Permission $permission): string => $permission->value, array_filter(
                Permission::cases(),
                fn (Permission $permission): bool => $permission->fixedBecause($role) === null
                    ? in_array($permission, $chosen, true)
                    : in_array($permission->value, $before, true),
            )));

            $added = array_values(array_diff($after, $before));
            $removed = array_values(array_diff($before, $after));

            if ($added === [] && $removed === []) {
                return false;
            }

            $model->syncPermissions($after);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $this->audit->record($by, 'role.permissions_changed', $model, [
                'added' => [null, $added === [] ? null : $this->labels($added)],
                'removed' => [$removed === [] ? null : $this->labels($removed), null],
            ]);

            return true;
        });
    }

    /** @param  list<string>  $values */
    private function labels(array $values): string
    {
        return implode('; ', array_map(fn (string $value): string => Permission::tryFrom($value)?->label() ?? $value, $values));
    }
}
