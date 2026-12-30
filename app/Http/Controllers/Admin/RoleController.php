<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\RolePermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role as RoleModel;

/** Permissions belong to a role, never to one person. */
class RoleController extends Controller
{
    public function index(): Response
    {
        $given = RoleModel::query()->where('guard_name', 'web')->with('permissions')->get()->keyBy('name');
        $people = User::query()->active()->whereHas('roles')->with('roles')->orderBy('name')->get()
            ->groupBy(fn (User $user): string => (string) $user->getRoleNames()->first());

        return Inertia::render('admin/roles', [
            'roles' => array_map(fn (Role $role): array => [
                'value' => $role->value,
                'label' => $role->label(),
                'people' => $people->get($role->value)?->pluck('name')->all() ?? [],
                'editable' => $role !== Role::Administrator,
                // Why each one that cannot be moved for this role is fixed.
                'fixed' => array_filter(array_combine(
                    array_column(Permission::cases(), 'value'),
                    array_map(fn (Permission $permission): ?string => $permission->fixedBecause($role), Permission::cases()),
                )),
                'permissions' => $role === Role::Administrator
                    ? array_column(Permission::cases(), 'value')
                    : $given->get($role->value)?->permissions->pluck('name')->all() ?? [],
            ], Role::cases()),
            'groups' => array_map(fn (string $group): array => [
                'name' => $group,
                'permissions' => array_values(array_map(fn (Permission $permission): array => [
                    'value' => $permission->value,
                    'label' => $permission->label(),
                ], array_filter(Permission::cases(), fn (Permission $permission): bool => $permission->group() === $group))),
            ], Permission::GROUPS),
        ]);
    }

    public function update(Request $request, string $role, RolePermissions $permissions): RedirectResponse
    {
        $role = Role::tryFrom($role);
        abort_if($role === null, 404);

        $data = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::enum(Permission::class)],
        ]);

        $changed = $permissions->set($request->user(), $role, array_values(array_map(fn (string $value): Permission => Permission::from($value), $data['permissions'])));
        Inertia::flash('toast', ['type' => $changed ? 'success' : 'info', 'message' => $changed ? "What a {$role->label()} can do is saved." : 'Nothing changed.']);

        return back(303);
    }
}
