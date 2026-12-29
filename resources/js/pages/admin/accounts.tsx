import { Head, Link, useForm } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import {
    AdminGrid,
    CanList,
    SearchField,
    SideCard,
    useListFilters,
} from '@/components/admin/ui';
import { Paging } from '@/components/staff/paging';
import { iconButton } from '@/components/staff/row-actions';
import { Select } from '@/components/staff/select';
import {
    Avatar,
    Badge,
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    StaffButton,
    TabCount,
    tabClass,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { accounts as accountsPage } from '@/routes/admin';
import { show, store } from '@/routes/admin/accounts';
import type {
    AccountRow,
    Paging as PagingData,
    RoleOption,
} from '@/types/admin';

type Filters = { q: string; role: string | null; tab: string };

type Props = {
    filters: Filters;
    counts: { active: number; deactivated: number };
    roles: RoleOption[];
    paging: PagingData;
    accounts: AccountRow[];
};

const columns: [string, string][] = [
    ['Person', ''],
    ['Role', 'w-[22%]'],
    ['Two-factor', 'w-[13%]'],
    ['Last sign-in', 'w-[17%]'],
    ['', 'w-[64px]'],
];

/** Everyone on the team who can sign in. */
export default function Accounts({
    filters,
    counts,
    roles,
    paging,
    accounts,
}: Props) {
    const { search, find, apply } = useListFilters(accountsPage().url, filters);

    return (
        <>
            <Head title="Accounts" />
            <PageHead title="Accounts">
                Everyone on the team who can sign in. Clients make their own
                accounts.
            </PageHead>

            <AdminGrid side={<AddAccount roles={roles} />}>
                <div
                    role="tablist"
                    aria-label="Accounts"
                    className="flex gap-2 lg:gap-4 lg:border-b lg:border-neutral-200"
                >
                    {(['active', 'deactivated'] as const).map((tab) => (
                        <button
                            key={tab}
                            type="button"
                            role="tab"
                            aria-selected={filters.tab === tab}
                            onClick={() => apply({ tab, q: search })}
                            className={tabClass(filters.tab === tab)}
                        >
                            {tab === 'active' ? 'Active' : 'Deactivated'}
                            <TabCount count={counts[tab]} />
                        </button>
                    ))}
                </div>

                <div className="flex flex-col gap-3 sm:flex-row">
                    <SearchField
                        id="account-search"
                        label="Search by name or email"
                        value={search}
                        onChange={find}
                    />
                    <div className="sm:w-60">
                        <label htmlFor="account-role" className="sr-only">
                            Role
                        </label>
                        <Select
                            id="account-role"
                            value={filters.role ?? ''}
                            onChange={(event) =>
                                apply({ role: event.target.value || null })
                            }
                        >
                            <option value="">All roles</option>
                            {roles.map((role) => (
                                <option key={role.value} value={role.value}>
                                    {role.label}
                                </option>
                            ))}
                        </Select>
                    </div>
                </div>

                <section
                    aria-label="Staff accounts"
                    className="rounded-md border border-neutral-200"
                >
                    {accounts.length === 0 ? (
                        <EmptyRow>
                            {filters.q || filters.role
                                ? 'No account matches. Try another name or role.'
                                : filters.tab === 'active'
                                  ? 'No staff accounts yet. Add the first one.'
                                  : 'No deactivated accounts.'}
                        </EmptyRow>
                    ) : (
                        <>
                            <div className="hidden overflow-x-auto lg:block">
                                <table className="w-full min-w-[720px] table-fixed border-collapse">
                                    <thead>
                                        <tr className="border-b border-neutral-200">
                                            {columns.map(([name, width]) => (
                                                <th
                                                    key={name || 'actions'}
                                                    scope="col"
                                                    className={cn(
                                                        thClass,
                                                        'first:pl-5 last:pr-5',
                                                        width,
                                                    )}
                                                >
                                                    {name || (
                                                        <span className="sr-only">
                                                            Actions
                                                        </span>
                                                    )}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-neutral-200">
                                        {accounts.map((row) => (
                                            <tr key={row.id}>
                                                <th
                                                    scope="row"
                                                    className="py-3 pr-3 pl-5 text-left font-normal"
                                                >
                                                    <Person row={row} />
                                                </th>
                                                <td className="p-3 text-sm">
                                                    {row.role}
                                                </td>
                                                <td className="p-3 text-sm">
                                                    {row.two_factor
                                                        ? 'On'
                                                        : 'Off'}
                                                </td>
                                                <td className="p-3 text-sm">
                                                    <SignIn row={row} />
                                                </td>
                                                <td className="py-3 pr-5 pl-3">
                                                    <div className="flex justify-end">
                                                        <Link
                                                            href={show(row.id)}
                                                            aria-label={`Edit ${row.name}`}
                                                            className={
                                                                iconButton
                                                            }
                                                        >
                                                            <Pencil
                                                                aria-hidden={
                                                                    true
                                                                }
                                                                className="size-4"
                                                            />
                                                        </Link>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <ul className="divide-y divide-neutral-200 lg:hidden">
                                {accounts.map((row) => (
                                    <li key={row.id}>
                                        <Link
                                            href={show(row.id)}
                                            className="flex items-center gap-3 px-4 py-3"
                                        >
                                            <Person row={row} />
                                            <span className="ml-auto shrink-0 text-right text-[13px]">
                                                <span className="block">
                                                    {row.role}
                                                </span>
                                                <SignIn row={row} />
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </section>
                <Paging paging={paging} list="accounts" />
            </AdminGrid>
        </>
    );
}

function Person({ row }: { row: AccountRow }) {
    return (
        <span className="flex min-w-0 items-center gap-3">
            <Avatar name={row.name} />
            <span className="min-w-0">
                <span className="block truncate font-semibold">{row.name}</span>
                <span className="block truncate text-[13px] text-quiet">
                    {row.email}
                </span>
            </span>
        </span>
    );
}

function SignIn({ row }: { row: AccountRow }) {
    if (row.last_sign_in === null) {
        return <Badge label="Not signed in yet" tone="amber" />;
    }

    return <span>{row.last_sign_in}</span>;
}

function AddAccount({ roles }: { roles: RoleOption[] }) {
    const form = useForm({
        name: '',
        email: '',
        phone: '',
        role: '',
        password: '',
    });
    const role = roles.find((one) => one.value === form.data.role);

    return (
        <SideCard title="Add an account">
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(store(), {
                        preserveScroll: true,
                        onSuccess: () => form.reset(),
                    });
                }}
                className="flex flex-col gap-4"
            >
                <Field id="new-name" label="Full name" error={form.errors.name}>
                    <input
                        id="new-name"
                        required
                        maxLength={255}
                        autoComplete="off"
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        aria-invalid={!!form.errors.name}
                        className={inputClass}
                    />
                </Field>
                <Field id="new-email" label="Email" error={form.errors.email}>
                    <input
                        id="new-email"
                        type="email"
                        required
                        maxLength={255}
                        autoComplete="off"
                        value={form.data.email}
                        onChange={(event) =>
                            form.setData('email', event.target.value)
                        }
                        aria-invalid={!!form.errors.email}
                        className={inputClass}
                    />
                </Field>
                <Field
                    id="new-phone"
                    label="Cell phone"
                    optional
                    error={form.errors.phone}
                >
                    <input
                        id="new-phone"
                        type="tel"
                        maxLength={30}
                        autoComplete="off"
                        value={form.data.phone}
                        onChange={(event) =>
                            form.setData('phone', event.target.value)
                        }
                        aria-invalid={!!form.errors.phone}
                        className={inputClass}
                    />
                </Field>
                <Field id="new-role" label="Role" error={form.errors.role}>
                    <Select
                        id="new-role"
                        required
                        value={form.data.role}
                        onChange={(event) =>
                            form.setData('role', event.target.value)
                        }
                        aria-invalid={!!form.errors.role}
                    >
                        <option value="" disabled>
                            Choose a role
                        </option>
                        {roles.map((one) => (
                            <option key={one.value} value={one.value}>
                                {one.label}
                            </option>
                        ))}
                    </Select>
                </Field>
                {role && (
                    <CanList
                        title={`What a ${role.label} can do`}
                        items={role.can}
                    />
                )}
                <Field
                    id="new-password"
                    label="Temporary password"
                    hint="They must change it the first time they sign in."
                    error={form.errors.password}
                >
                    <input
                        id="new-password"
                        required
                        minLength={8}
                        autoComplete="new-password"
                        value={form.data.password}
                        onChange={(event) =>
                            form.setData('password', event.target.value)
                        }
                        aria-invalid={!!form.errors.password}
                        className={inputClass}
                    />
                </Field>
                <StaffButton type="submit" disabled={form.processing}>
                    Create account
                </StaffButton>
            </form>
        </SideCard>
    );
}

Accounts.layout = {
    breadcrumbs: [{ title: 'Accounts', href: accountsPage() }],
};
