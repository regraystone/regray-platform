import { Head, useForm } from '@inertiajs/react';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { Pencil } from 'lucide-react';
import { useState } from 'react';
import { CatalogDrawer } from '@/components/admin/catalog/drawer';
import { CatalogTable } from '@/components/admin/catalog/list-parts';
import { Details } from '@/components/staff/details';
import { NoMenu, RowMenu, ViewButton } from '@/components/staff/row-actions';
import { FormDialog } from '@/components/staff/supply-window';
import { PageHead } from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useWindows } from '@/hooks/use-windows';
import { cn } from '@/lib/utils';
import { accounts, roles as rolesPage } from '@/routes/admin';
import { update } from '@/routes/admin/roles';
import type { PermissionGroup, RoleRow } from '@/types/admin';

const columns: [string, string][] = [
    ['Role', ''],
    ['People', 'w-[18%]'],
    ['Permissions', 'w-[36%]'],
    ['Actions', 'w-[120px] text-right'],
];

const names = new Intl.ListFormat('en-GB', { type: 'conjunction' });

const people = (count: number) =>
    `${count} ${count === 1 ? 'person' : 'people'}`;

/** What each role can do. A permission belongs to a role, never to one person. */
export default function Roles({
    roles,
    groups,
}: {
    roles: RoleRow[];
    groups: PermissionGroup[];
}) {
    const { opened, open, close } = useWindows<{
        window: 'view' | 'edit';
        role: RoleRow;
    }>();
    const total = groups.reduce(
        (sum, group) => sum + group.permissions.length,
        0,
    );
    const has = (role: RoleRow) =>
        role.editable
            ? `${role.permissions.length} of ${total}`
            : `All ${total}`;
    const actions = (role: RoleRow) => (
        <div className="flex justify-end">
            <ViewButton
                name={role.label}
                onClick={() => open({ window: 'view', role })}
            />
            {role.editable ? (
                <RowMenu name={role.label}>
                    <DropdownMenuItem
                        onSelect={() => open({ window: 'edit', role })}
                    >
                        <Pencil aria-hidden={true} className="size-4" />
                        Edit permissions
                    </DropdownMenuItem>
                </RowMenu>
            ) : (
                <NoMenu />
            )}
        </div>
    );

    return (
        <>
            <Head title="Roles" />
            <PageHead title="Roles">
                What each role can do. A permission belongs to a role, never to
                one person.
            </PageHead>

            <div className="hidden lg:block">
                <CatalogTable label="Roles" columns={columns} empty={null}>
                    {roles.map((role) => (
                        <tr key={role.value}>
                            <th
                                scope="row"
                                className="py-3 pr-3 pl-5 text-left font-semibold"
                            >
                                {role.label}
                            </th>
                            <td className="p-3">
                                {people(role.people.length)}
                            </td>
                            <td className="p-3">{has(role)}</td>
                            <td className="py-3 pr-2.5 pl-3">
                                {actions(role)}
                            </td>
                        </tr>
                    ))}
                </CatalogTable>
            </div>
            <ul className="divide-y divide-neutral-200 border-b border-neutral-200 lg:hidden">
                {roles.map((role) => (
                    <li
                        key={role.value}
                        className="flex items-center justify-between gap-3 py-3"
                    >
                        <div className="min-w-0 text-[13px] text-quiet">
                            <p className="text-sm font-semibold text-neutral-950">
                                {role.label}
                            </p>
                            <p>{people(role.people.length)}</p>
                            <p>{has(role)} permissions</p>
                        </div>
                        {actions(role)}
                    </li>
                ))}
            </ul>

            {opened?.window === 'view' && (
                <CatalogDrawer
                    open
                    mode="view"
                    title={opened.role.label}
                    description={`${has(opened.role)} permissions`}
                    processing={false}
                    onClose={() => close(false)}
                    onSubmit={() => close(false)}
                >
                    <Details
                        lined
                        rows={[
                            [
                                'People',
                                opened.role.people.join(', ') || 'Nobody',
                            ],
                            ...groups.map((group): [string, string | null] => {
                                const count = group.permissions.filter((one) =>
                                    opened.role.permissions.includes(one.value),
                                ).length;

                                return [
                                    group.name,
                                    count > 0
                                        ? `${count} ${count === 1 ? 'permission' : 'permissions'}`
                                        : null,
                                ];
                            }),
                        ]}
                    />
                </CatalogDrawer>
            )}
            {opened?.window === 'edit' && (
                <EditRole
                    role={opened.role}
                    groups={groups}
                    onClose={() => close(false)}
                />
            )}
        </>
    );
}

/** Every permission to tick, then a window with what changes. A fixed one stays as it is. */
function EditRole({
    role,
    groups,
    onClose,
}: {
    role: RoleRow;
    groups: PermissionGroup[];
    onClose: () => void;
}) {
    const [isAsking, setIsAsking] = useState(false);
    const form = useForm({ permissions: role.permissions });
    const chosen = form.data.permissions;
    const all = groups.flatMap((group) => group.permissions);
    const labels = (from: string[], without: string[]) =>
        all
            .filter(
                (one) =>
                    from.includes(one.value) && !without.includes(one.value),
            )
            .map((one) => one.label);
    const added = labels(chosen, role.permissions);
    const removed = labels(role.permissions, chosen);

    return (
        <>
            <FormDialog
                onOpenChange={onClose}
                className="sm:max-w-[912px]"
                title={`What ${role.label} can do`}
                description={`${people(role.people.length)} ${role.people.length === 1 ? 'has' : 'have'} this role`}
                back="Cancel"
                confirm="Save changes"
                disabled={added.length + removed.length === 0}
                processing={form.processing}
                onSubmit={() => setIsAsking(true)}
            >
                <div className="gap-8 sm:columns-2">
                    {groups.map((group) => (
                        <fieldset
                            key={group.name}
                            className="mb-6 break-inside-avoid"
                        >
                            <legend className="mb-1 text-sm font-semibold">
                                {group.name}
                            </legend>
                            {group.permissions.map((one) => (
                                <label
                                    key={one.value}
                                    className={cn(
                                        'flex items-start gap-2.5 py-1.5 text-sm max-sm:py-3',
                                        !role.fixed[one.value] &&
                                            'cursor-pointer',
                                    )}
                                >
                                    <input
                                        type="checkbox"
                                        checked={chosen.includes(one.value)}
                                        disabled={!!role.fixed[one.value]}
                                        onChange={(event) =>
                                            form.setData(
                                                'permissions',
                                                event.target.checked
                                                    ? [...chosen, one.value]
                                                    : chosen.filter(
                                                          (value) =>
                                                              value !==
                                                              one.value,
                                                      ),
                                            )
                                        }
                                        className="size-5 shrink-0 accent-neutral-900"
                                    />
                                    <span className="min-w-0">
                                        {one.label}
                                        {role.fixed[one.value] && (
                                            <span className="block text-[13px] text-quiet">
                                                {role.fixed[one.value]}
                                            </span>
                                        )}
                                    </span>
                                </label>
                            ))}
                        </fieldset>
                    ))}
                </div>
            </FormDialog>
            {isAsking && (
                <FormDialog
                    onOpenChange={() => setIsAsking(false)}
                    className="sm:max-w-[432px]"
                    title={`Change what ${role.label} can do?`}
                    back="Cancel"
                    confirm="Save changes"
                    processing={form.processing}
                    onSubmit={() =>
                        form.submit(update(role.value), {
                            preserveScroll: true,
                            onSuccess: unlessBlocked(onClose),
                            onError: () => setIsAsking(false),
                        })
                    }
                >
                    <Details
                        lined
                        rows={[
                            ['Added', added.join('; ') || 'Nothing'],
                            ['Removed', removed.join('; ') || 'Nothing'],
                        ]}
                    />
                    <p className="text-sm">
                        {role.people.length > 0
                            ? `It applies right away to ${names.format(role.people)}.`
                            : 'Nobody has this role yet.'}
                    </p>
                </FormDialog>
            )}
        </>
    );
}

Roles.layout = {
    breadcrumbs: [
        { title: 'Team', href: accounts() },
        { title: 'Roles', href: rolesPage() },
    ],
};
