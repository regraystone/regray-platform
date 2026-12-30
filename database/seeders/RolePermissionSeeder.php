<?php

namespace Database\Seeders;

use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * The roles and what each may do. Run again, it brings them up to date
 * without undoing what the Administrator changed on the Roles page: a new
 * role or a new permission starts as Role::permissions() says, the fixed
 * permissions always follow it, and the Administrator has all of them.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $existing = PermissionModel::query()->pluck('name')->all();
        $new = [];

        foreach (Permission::cases() as $permission) {
            PermissionModel::findOrCreate($permission->value, 'web');

            if (! in_array($permission->value, $existing, true)) {
                $new[] = $permission;
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Role::cases() as $role) {
            $model = RoleModel::query()->where(['name' => $role->value, 'guard_name' => 'web'])->first();
            $given = $role->permissions();

            if ($model === null || $role === Role::Administrator) {
                ($model ?? RoleModel::create(['name' => $role->value, 'guard_name' => 'web']))
                    ->syncPermissions(array_map(fn (Permission $permission): string => $permission->value, $given));

                continue;
            }

            foreach (Permission::cases() as $permission) {
                $should = in_array($permission, $given, true);

                if ($should && (in_array($permission, $new, true) || $permission->fixedBecause($role) !== null)) {
                    $model->givePermissionTo($permission->value);
                } elseif (! $should && $permission->fixedBecause($role) !== null) {
                    $model->revokePermissionTo($permission->value);
                }
            }
        }
    }
}
