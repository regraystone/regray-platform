import { Head, Link, useForm } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { ActionBar, PageHead, StaffButton } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { roles as rolesPage } from '@/routes/admin';
import { update } from '@/routes/admin/roles';
import type { PermissionGroup } from '@/types/admin';

type Props = {
    role: string;
    roles: { value: string; label: string; people: number }[];
    editable: boolean;
    total: number;
    groups: PermissionGroup[];
};

/** What each role can do. Permissions belong to a role, never to one person. */
export default function Roles({ role, roles, editable, total, groups }: Props) {
    const all = groups.flatMap((group) => group.permissions);
    const form = useForm({
        permissions: all.filter((item) => item.on).map((item) => item.value),
    });
    const chosen = roles.find((one) => one.value === role);

    const toggle = (value: string, on: boolean) =>
        form.setData(
            'permissions',
            on
                ? [...form.data.permissions, value]
                : form.data.permissions.filter((one) => one !== value),
        );

    const save = (size: 'base' | 'bar') => (
        <StaffButton
            size={size}
            type="submit"
            form="role-form"
            disabled={!editable || form.processing || !form.isDirty}
        >
            Save changes
        </StaffButton>
    );

    return (
        <>
            <Head title="Roles" />
            <PageHead title="Roles" action={save('base')}>
                What each role can do. Permissions belong to a role, never to
                one person.
            </PageHead>

            <div className="grid gap-6 pb-28 lg:grid-cols-[260px_minmax(0,1fr)] lg:items-start lg:pb-0">
                <nav
                    aria-label="Staff roles"
                    className="rounded-md border border-neutral-200"
                >
                    <ul className="flex gap-2 overflow-x-auto p-2 lg:flex-col lg:gap-0 lg:p-0">
                        {roles.map((one) => (
                            <li key={one.value} className="shrink-0">
                                <Link
                                    href={rolesPage({
                                        query: { role: one.value },
                                    })}
                                    preserveScroll
                                    aria-current={
                                        one.value === role ? 'page' : undefined
                                    }
                                    className={cn(
                                        'flex min-h-11 items-center justify-between gap-3 rounded-md px-4 py-2 text-sm lg:rounded-none lg:border-b lg:border-neutral-100',
                                        one.value === role
                                            ? 'bg-neutral-900 font-semibold text-neutral-50'
                                            : 'hover:bg-neutral-100',
                                    )}
                                >
                                    {one.label}
                                    <span
                                        className={cn(
                                            'text-xs',
                                            one.value === role
                                                ? 'text-neutral-300'
                                                : 'text-quiet',
                                        )}
                                    >
                                        {one.people}{' '}
                                        {one.people === 1 ? 'person' : 'people'}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </nav>

                <form
                    id="role-form"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(update(role), {
                            preserveScroll: true,
                            onSuccess: () => form.setDefaults(),
                        });
                    }}
                    className="flex min-w-0 flex-col gap-4"
                >
                    <div>
                        <h2 className="text-xl font-bold tracking-[-0.02em]">
                            {chosen?.label}
                        </h2>
                        <p className="text-sm text-quiet">
                            {editable
                                ? `${form.data.permissions.length} of ${total} permissions`
                                : `All ${total} permissions`}
                        </p>
                    </div>
                    <p className="rounded-md border border-slate-200 bg-slate-100 px-4 py-3 text-sm text-slate-700">
                        {editable
                            ? 'Quotation and refund approvals stay with the owner and the Administrator, and the Administrator’s own work stays with them. A locked permission opens a role’s own pages, so it stays with that role.'
                            : 'The Administrator has every permission, so this role has nothing to switch on.'}
                    </p>

                    <div className="gap-4 lg:columns-2 [&>*]:mb-4 [&>*]:break-inside-avoid">
                        {groups.map((group) => (
                            <fieldset
                                key={group.name}
                                className="rounded-md border border-neutral-200"
                            >
                                <legend className="sr-only">
                                    {group.name}
                                </legend>
                                <p className="border-b border-neutral-200 px-5 py-3 font-semibold">
                                    {group.name}
                                </p>
                                <ul className="flex flex-col px-5 py-2">
                                    {group.permissions.map((item) => {
                                        const on = editable
                                            ? form.data.permissions.includes(
                                                  item.value,
                                              )
                                            : true;
                                        const locked =
                                            !editable || item.fixed !== null;

                                        return (
                                            <li key={item.value}>
                                                <label
                                                    className={cn(
                                                        'flex items-start gap-3 py-2 text-sm',
                                                        locked
                                                            ? 'cursor-default'
                                                            : 'cursor-pointer',
                                                    )}
                                                >
                                                    <input
                                                        type="checkbox"
                                                        checked={on}
                                                        disabled={locked}
                                                        onChange={(event) =>
                                                            toggle(
                                                                item.value,
                                                                event.target
                                                                    .checked,
                                                            )
                                                        }
                                                        className="mt-0.5 size-4 shrink-0 accent-neutral-900"
                                                    />
                                                    <span className="min-w-0">
                                                        {item.label}
                                                        {item.fixed && (
                                                            <span className="mt-0.5 flex items-center gap-1 text-[13px] text-quiet">
                                                                <Lock
                                                                    aria-hidden={
                                                                        true
                                                                    }
                                                                    className="size-3"
                                                                />
                                                                {item.fixed}
                                                            </span>
                                                        )}
                                                    </span>
                                                </label>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </fieldset>
                        ))}
                    </div>
                    <p className="text-[13px] text-quiet">
                        The Administrator has every permission. Clients have
                        their own, such as accepting a quotation and paying
                        online, which do not change here.
                    </p>
                </form>
            </div>

            <ActionBar>{save('bar')}</ActionBar>
        </>
    );
}

Roles.layout = {
    breadcrumbs: [{ title: 'Roles', href: rolesPage() }],
};
