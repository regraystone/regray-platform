<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Presenters\AccountPresenter;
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
    public function index(Request $request): Response
    {
        $role = Role::tryFrom($request->string('role')->toString()) ?? Role::Sales;
        $given = RoleModel::query()->where(['name' => $role->value, 'guard_name' => 'web'])->with('permissions')->firstOrFail()->permissions->pluck('name')->all();
        $headcounts = AccountPresenter::headcounts();

        return Inertia::render('admin/roles', [
            'role' => $role->value,
            'roles' => array_map(fn (Role $one): array => [
                'value' => $one->value,
                'label' => $one->label(),
                'people' => $headcounts[$one->value] ?? 0,
            ], Role::cases()),
            'editable' => $role !== Role::Administrator,
            'total' => count(Permission::cases()),
            'groups' => array_map(fn (string $group): array => [
                'name' => $group,
                'permissions' => array_values(array_map(fn (Permission $permission): array => [
                    'value' => $permission->value,
                    'label' => $permission->label(),
                    'on' => $role === Role::Administrator || in_array($permission->value, $given, true),
                    'fixed' => $role === Role::Administrator ? 'The Administrator has every permission' : $permission->fixedBecause(),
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
