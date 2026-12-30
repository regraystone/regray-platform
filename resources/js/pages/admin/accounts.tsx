import type { Page } from '@inertiajs/core';
import { Head, router, useForm } from '@inertiajs/react';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import {
    Ban,
    Copy,
    KeyRound,
    Pencil,
    Plus,
    RotateCcw,
    ShieldOff,
} from 'lucide-react';
import { useState } from 'react';
import {
    CatalogTable,
    ListToolbar,
} from '@/components/admin/catalog/list-parts';
import { CatalogDrawer } from '@/components/admin/catalog/drawer';
import { firstName, useListFilters } from '@/components/admin/ui';
import { ViewWindow } from '@/components/admin/view-window';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import { Details } from '@/components/staff/details';
import { Options } from '@/components/staff/inquiry-table';
import { Paging } from '@/components/staff/paging';
import {
    dangerItem,
    RowMenu,
    ViewButton,
} from '@/components/staff/row-actions';
import { Select } from '@/components/staff/select';
import { FormDialog, WhatHappens } from '@/components/staff/supply-window';
import {
    Avatar,
    Badge,
    EmptyRow,
    Field,
    inputClass,
    labelClass,
    PageHead,
    StaffButton,
    TabCount,
    tabClass,
} from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useClipboard } from '@/hooks/use-clipboard';
import { useWindows } from '@/hooks/use-windows';
import { accounts as accountsPage } from '@/routes/admin';
import {
    deactivate,
    password,
    reactivate,
    store,
    twoFactor,
    update,
} from '@/routes/admin/accounts';
import { leads, visits } from '@/routes/marketing';
import { inquiries } from '@/routes/owner';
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
    /** How many permissions there are. */
    permissions: number;
    paging: PagingData;
    accounts: AccountRow[];
};

/** Sent once, right after an account is made or reset. */
type NewPassword = { name: string; email: string; password: string };

type Opened =
    | { window: 'add' }
    | {
          window:
              | 'view'
              | 'edit'
              | 'password'
              | 'two-factor'
              | 'deactivate'
              | 'reactivate';
          account: AccountRow;
      };

const columns: [string, string][] = [
    ['Person', ''],
    ['Email', 'w-[26%]'],
    ['Role', 'w-[20%]'],
    ['Last sign-in', 'w-[17%]'],
    ['Actions', 'w-[120px] text-right'],
];

/** Everyone on the team who can sign in. Each change opens in its own window. */
export default function Accounts({
    filters,
    counts,
    roles,
    permissions,
    paging,
    accounts,
}: Props) {
    const { search, find, apply } = useListFilters(accountsPage().url, filters);
    const { opened, open, close } = useWindows<Opened>();
    const account = opened && 'account' in opened ? opened.account : null;
    const done = () => close(false);
    const [given, setGiven] = useState<NewPassword | null>(null);
    const give = (page: Page) =>
        setGiven(
            (page.flash as { new_password?: NewPassword } | undefined)
                ?.new_password ?? null,
        );

    const add = (className: string) => (
        <StaffButton
            className={className}
            onClick={() => open({ window: 'add' })}
        >
            <Plus aria-hidden={true} className="size-4" />
            Add account
        </StaffButton>
    );
    const actions = (row: AccountRow) => (
        <div className="flex justify-end">
            <ViewButton
                name={row.name}
                onClick={() => open({ window: 'view', account: row })}
            />
            <RowMenu name={row.name}>
                {row.deactivated ? (
                    <DropdownMenuItem
                        onSelect={() =>
                            open({ window: 'reactivate', account: row })
                        }
                    >
                        <RotateCcw aria-hidden={true} className="size-4" />
                        Reactivate
                    </DropdownMenuItem>
                ) : (
                    <>
                        <DropdownMenuItem
                            onSelect={() =>
                                open({ window: 'edit', account: row })
                            }
                        >
                            <Pencil aria-hidden={true} className="size-4" />
                            Edit
                        </DropdownMenuItem>
                        {!row.is_me && (
                            <>
                                <DropdownMenuItem
                                    onSelect={() =>
                                        open({
                                            window: 'password',
                                            account: row,
                                        })
                                    }
                                >
                                    <KeyRound
                                        aria-hidden={true}
                                        className="size-4"
                                    />
                                    Reset password
                                </DropdownMenuItem>
                                {row.two_factor && (
                                    <DropdownMenuItem
                                        onSelect={() =>
                                            open({
                                                window: 'two-factor',
                                                account: row,
                                            })
                                        }
                                    >
                                        <ShieldOff
                                            aria-hidden={true}
                                            className="size-4"
                                        />
                                        Turn off two-factor
                                    </DropdownMenuItem>
                                )}
                                <DropdownMenuItem
                                    className={dangerItem}
                                    onSelect={() =>
                                        open({
                                            window: 'deactivate',
                                            account: row,
                                        })
                                    }
                                >
                                    <Ban
                                        aria-hidden={true}
                                        className="size-4"
                                    />
                                    Deactivate
                                </DropdownMenuItem>
                            </>
                        )}
                    </>
                )}
            </RowMenu>
        </div>
    );

    const empty =
        filters.q || filters.role
            ? 'Nobody matches. Try another name or role.'
            : filters.tab === 'deactivated'
              ? 'No deactivated accounts.'
              : 'No accounts yet.';

    return (
        <>
            <Head title="Accounts" />
            <PageHead title="Accounts" action={add('')}>
                Everyone on the team who can sign in.
                <span className="max-lg:hidden">
                    {' '}
                    Clients make their own accounts.
                </span>
            </PageHead>
            {add('w-full lg:hidden')}

            <div className="flex flex-col gap-3 lg:gap-0">
                <div
                    role="group"
                    aria-label="Accounts to show"
                    className="flex gap-2 lg:mb-3 lg:gap-0 lg:border-b lg:border-neutral-200"
                >
                    {(
                        [
                            ['active', 'Active', counts.active],
                            ['deactivated', 'Deactivated', counts.deactivated],
                        ] as const
                    ).map(([tab, label, count]) => (
                        <button
                            key={tab}
                            type="button"
                            aria-pressed={filters.tab === tab}
                            onClick={() => apply({ tab })}
                            className={`${tabClass(filters.tab === tab)} cursor-pointer`}
                        >
                            {label}
                            <TabCount count={count} />
                        </button>
                    ))}
                </div>
                <div className="lg:mb-4">
                    <ListToolbar
                        id="account-search"
                        label="Search by name or email"
                        search={search}
                        onSearch={find}
                    >
                        <div className="flex items-center gap-2.5">
                            <label
                                htmlFor="account-role"
                                className={labelClass}
                            >
                                Role
                            </label>
                            <div className="flex-1 sm:w-[190px]">
                                <Select
                                    id="account-role"
                                    value={filters.role ?? ''}
                                    onChange={(event) =>
                                        apply({
                                            role: event.target.value || null,
                                        })
                                    }
                                >
                                    <option value="">All roles</option>
                                    <Options options={roles} />
                                </Select>
                            </div>
                        </div>
                    </ListToolbar>
                </div>

                <div id="account-list" className="scroll-mt-20">
                    <div className="hidden lg:block">
                        <CatalogTable
                            label="Accounts"
                            columns={columns}
                            empty={accounts.length > 0 ? null : empty}
                        >
                            {accounts.map((row) => (
                                <tr key={row.id}>
                                    <th
                                        scope="row"
                                        className="py-3 pr-3 pl-5 text-left font-semibold"
                                    >
                                        <span className="flex items-center gap-3">
                                            <Avatar name={row.name} />
                                            <span className="min-w-0 break-words">
                                                {row.name}
                                            </span>
                                        </span>
                                    </th>
                                    <td className="p-3 break-words">
                                        {row.email}
                                    </td>
                                    <td className="p-3">{row.role_label}</td>
                                    <td className="p-3">
                                        {row.last_sign_in ?? <NotYet />}
                                    </td>
                                    <td className="py-3 pr-2.5 pl-3">
                                        {actions(row)}
                                    </td>
                                </tr>
                            ))}
                        </CatalogTable>
                    </div>
                    <ul className="divide-y divide-neutral-200 border-b border-neutral-200 lg:hidden">
                        {accounts.length === 0 && (
                            <li>
                                <EmptyRow>{empty}</EmptyRow>
                            </li>
                        )}
                        {accounts.map((row) => (
                            <li
                                key={row.id}
                                className="flex items-center justify-between gap-3 py-3"
                            >
                                <div className="min-w-0 text-[13px] text-quiet">
                                    <p className="text-sm font-semibold break-words text-neutral-950">
                                        {row.name}
                                    </p>
                                    <p>{row.role_label}</p>
                                    <p>
                                        {row.signed_in
                                            ? `Signed in ${row.signed_in}`
                                            : 'Not signed in yet'}
                                    </p>
                                </div>
                                {actions(row)}
                            </li>
                        ))}
                    </ul>
                    <div className="-mx-4 lg:-mx-5">
                        <Paging paging={paging} list="account-list" />
                    </div>
                </div>
            </div>

            {opened?.window === 'add' && (
                <AccountForm roles={roles} onPassword={give} onClose={done} />
            )}
            {account && opened?.window === 'edit' && (
                <AccountForm
                    account={account}
                    roles={roles}
                    onPassword={give}
                    onClose={done}
                />
            )}
            {account && opened?.window === 'view' && (
                <CatalogDrawer
                    open
                    mode="view"
                    title={account.name}
                    description={
                        account.since
                            ? `On the team since ${account.since}`
                            : undefined
                    }
                    processing={false}
                    onClose={done}
                    onSubmit={done}
                >
                    <Details
                        lined
                        rows={[
                            ['Role', account.role_label],
                            ['Email', account.email],
                            ['Cell phone', account.phone || 'None'],
                            ['Two-factor', account.two_factor ? 'On' : 'Off'],
                            [
                                'Last sign-in',
                                account.last_sign_in ?? 'Not signed in yet',
                            ],
                            [
                                'Can do',
                                `${roles.find((role) => role.value === account.role)?.can ?? 0} of ${permissions} permissions`,
                            ],
                        ]}
                    />
                </CatalogDrawer>
            )}
            {account && opened?.window === 'password' && (
                <ResetPassword
                    account={account}
                    onPassword={give}
                    onClose={done}
                />
            )}
            {account && opened?.window === 'two-factor' && (
                <TurnOffTwoFactor account={account} onClose={done} />
            )}
            {account && opened?.window === 'deactivate' && (
                <Deactivate account={account} onClose={done} />
            )}
            <ConfirmDialog
                open={account !== null && opened?.window === 'reactivate'}
                title={`Reactivate ${account?.name}?`}
                description={`${firstName(account?.name ?? '')} can sign in again with the old password and role.`}
                confirm="Reactivate account"
                tone="solid"
                onClose={done}
                onConfirm={() => {
                    if (account) {
                        router.post(
                            reactivate(account.id).url,
                            {},
                            { preserveScroll: true, onFinish: done },
                        );
                    }
                }}
            />
            {given && (
                <GivePassword given={given} onClose={() => setGiven(null)} />
            )}
        </>
    );
}

function NotYet() {
    return <Badge label="Not signed in yet" tone="amber" />;
}

/** The password made for someone, to give to them. It is never shown again. */
function GivePassword({
    given,
    onClose,
}: {
    given: NewPassword;
    onClose: () => void;
}) {
    const [copied, copy] = useClipboard();
    const [failed, setFailed] = useState(false);
    const first = firstName(given.name);

    return (
        <ViewWindow
            title={`${first}’s password`}
            description="You see it only this once. Copy it before you close."
            rows={[
                ['Email', given.email],
                [
                    'Password',
                    <code className="font-mono text-base font-normal break-all select-all">
                        {given.password}
                    </code>,
                ],
            ]}
            action={
                <StaffButton
                    onClick={async () =>
                        setFailed(!(await copy(given.password)))
                    }
                >
                    <Copy aria-hidden={true} className="size-4" />
                    <span aria-live="polite">
                        {copied ? 'Copied' : 'Copy password'}
                    </span>
                </StaffButton>
            }
            onClose={onClose}
        >
            {failed && (
                <p role="alert" className="text-[13px] text-rose-700">
                    Could not copy. Select the password and copy it yourself.
                </p>
            )}
            <p className="text-[13px] text-quiet">
                Give it to {first} yourself. {first} chooses a new one at the
                first sign-in. If it gets lost, reset the password again.
            </p>
        </ViewWindow>
    );
}

/** Whose work has to move first, or null when none is open. */
function OpenWork({
    account,
    then,
    onClose,
}: {
    account: AccountRow;
    then: string;
    onClose: () => void;
}) {
    const {
        count,
        one,
        many,
        page,
        href,
        where = '',
    } = account.open.inquiries > 0
        ? {
              count: account.open.inquiries,
              one: 'open inquiry',
              many: 'open inquiries',
              page: 'Inquiries',
              href: inquiries(),
          }
        : account.open.leads > 0
          ? {
                count: account.open.leads,
                one: 'lead',
                many: 'leads',
                page: 'Leads',
                href: leads({ query: { q: account.name } }),
                where: ' Look under Qualified and Lost too.',
            }
          : {
                count: account.open.visits,
                one: 'showroom visit',
                many: 'showroom visits',
                page: 'Showroom visits',
                href: visits(),
            };
    const colleague =
        account.role === 'sales'
            ? 'sales person'
            : account.role === 'draftsman'
              ? 'draftsman'
              : `${account.role_label} person`;

    return (
        <ConfirmDialog
            open
            title={`${firstName(account.name)} still has ${count} ${count === 1 ? one : many}`}
            description={`Give ${count === 1 ? 'it' : 'them'} to another ${colleague} first.${where} Then you can ${then}.`}
            confirm={`Go to ${page}`}
            tone="solid"
            onClose={onClose}
            onConfirm={() => router.visit(href)}
        />
    );
}

const hasOpenWork = (account: AccountRow) =>
    account.open.inquiries + account.open.leads + account.open.visits > 0;

/** Adds an account, or changes one. A new role is asked about first. */
function AccountForm({
    account,
    roles,
    onPassword,
    onClose,
}: {
    account?: AccountRow;
    roles: RoleOption[];
    onPassword: (page: Page) => void;
    onClose: () => void;
}) {
    const [asking, setAsking] = useState<'role' | 'password' | null>(null);
    const form = useForm({
        name: account?.name ?? '',
        email: account?.email ?? '',
        phone: account?.phone ?? '',
        role: account?.role ?? '',
    });
    const first = firstName(account?.name ?? '');
    const newRole = roles.find((role) => role.value === form.data.role)?.label;

    const save = () =>
        form.submit(account ? update(account.id) : store(), {
            preserveScroll: true,
            onSuccess: (page) => {
                unlessBlocked(onClose)(page);
                onPassword(page);
            },
            onFinish: () => setAsking(null),
        });
    const input = (
        id: 'name' | 'email' | 'phone',
        label: string,
        type: string,
        required: boolean,
    ) => (
        <Field id={`account-${id}`} label={label} error={form.errors[id]}>
            <input
                id={`account-${id}`}
                type={type}
                required={required}
                maxLength={255}
                autoComplete="off"
                value={form.data[id]}
                onChange={(event) => form.setData(id, event.target.value)}
                aria-invalid={!!form.errors[id]}
                className={inputClass}
            />
        </Field>
    );

    return (
        <>
            <FormDialog
                onOpenChange={onClose}
                title={account ? `Edit ${account.name}` : 'Add an account'}
                description={
                    account?.since && `On the team since ${account.since}`
                }
                back="Cancel"
                confirm={account ? 'Save changes' : 'Create account'}
                processing={form.processing}
                onSubmit={() =>
                    account && form.data.role !== account.role
                        ? setAsking('role')
                        : save()
                }
            >
                {input('name', 'Full name', 'text', true)}
                <div className="grid items-start gap-5 sm:grid-cols-2 sm:gap-4">
                    {input('email', 'Email', 'email', true)}
                    {input(
                        'phone',
                        account ? 'Cell phone' : 'Cell phone (optional)',
                        'tel',
                        false,
                    )}
                </div>
                <Field
                    id="account-role-field"
                    label="Role"
                    hint={
                        account &&
                        `A new role changes what ${first} can open right away.`
                    }
                    error={form.errors.role}
                >
                    <Select
                        id="account-role-field"
                        required
                        value={form.data.role}
                        onChange={(event) =>
                            form.setData('role', event.target.value)
                        }
                        aria-invalid={!!form.errors.role}
                    >
                        <option value="">Choose a role</option>
                        <Options options={roles} />
                    </Select>
                </Field>
                {account?.is_me ? null : account ? (
                    <div className="flex items-center gap-3 border-t border-neutral-200 pt-4 max-sm:hidden">
                        <StaffButton
                            variant="outline"
                            size="tap"
                            className="shrink-0"
                            onClick={() => setAsking('password')}
                        >
                            Reset password
                        </StaffButton>
                        <p className="text-[13px] text-quiet">
                            {first} gets a new password and must change it at
                            the next sign-in.
                        </p>
                    </div>
                ) : (
                    <p className="text-[13px] text-quiet">
                        You see their password once the account is ready. They
                        must change it the first time they sign in.
                    </p>
                )}
            </FormDialog>
            {account && asking === 'role' && hasOpenWork(account) && (
                <OpenWork
                    account={account}
                    then="change the role"
                    onClose={() => setAsking(null)}
                />
            )}
            {account && asking === 'role' && !hasOpenWork(account) && (
                <FormDialog
                    onOpenChange={() => setAsking(null)}
                    className="sm:max-w-[432px]"
                    title={`Change ${account.name} to ${newRole}?`}
                    back="Cancel"
                    confirm="Change role"
                    processing={form.processing}
                    onSubmit={save}
                >
                    <WhatHappens
                        items={[
                            `${first} sees the ${newRole} pages at the next click.`,
                            `The ${account.role_label} pages close for ${first}.`,
                        ]}
                    />
                </FormDialog>
            )}
            {account && asking === 'password' && (
                <ResetPassword
                    account={account}
                    onPassword={onPassword}
                    onClose={() => setAsking(null)}
                />
            )}
        </>
    );
}

function ResetPassword({
    account,
    onPassword,
    onClose,
}: {
    account: AccountRow;
    onPassword: (page: Page) => void;
    onClose: () => void;
}) {
    const form = useForm({});
    const first = firstName(account.name);

    return (
        <FormDialog
            onOpenChange={onClose}
            title={`Reset ${first}’s password?`}
            description={account.email}
            back="Cancel"
            confirm="Reset password"
            processing={form.processing}
            onSubmit={() =>
                form.submit(password(account.id), {
                    preserveScroll: true,
                    onSuccess: (page) => {
                        unlessBlocked(onClose)(page);
                        onPassword(page);
                    },
                })
            }
        >
            <WhatHappens
                items={[
                    `${first} is signed out everywhere, and the old password stops working.`,
                    `You see the new password once, to give to ${first}.`,
                    `${first} chooses a new password at the next sign-in.`,
                ]}
            />
        </FormDialog>
    );
}

/** For someone who can no longer get a code. */
function TurnOffTwoFactor({
    account,
    onClose,
}: {
    account: AccountRow;
    onClose: () => void;
}) {
    const form = useForm({});
    const first = firstName(account.name);

    return (
        <FormDialog
            onOpenChange={onClose}
            title={`Turn off two-factor for ${first}?`}
            description={account.email}
            back="Cancel"
            confirm="Turn off two-factor"
            danger
            processing={form.processing}
            onSubmit={() =>
                form.submit(twoFactor(account.id), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(onClose),
                })
            }
        >
            <p className="text-sm">
                Do this only when {first} lost the phone and the recovery codes.
                Make sure it is really {first} who asks.
            </p>
            <WhatHappens
                items={[
                    `${first} is signed out everywhere.`,
                    `${first} signs in with only the password, with no code.`,
                    `If the role needs two-factor, ${first} sets it up again first.`,
                ]}
            />
        </FormDialog>
    );
}

/** Asks for the reason, or says whose work has to move first. */
function Deactivate({
    account,
    onClose,
}: {
    account: AccountRow;
    onClose: () => void;
}) {
    const form = useForm({ reason: '' });
    const first = firstName(account.name);

    if (hasOpenWork(account)) {
        return (
            <OpenWork
                account={account}
                then="deactivate the account"
                onClose={onClose}
            />
        );
    }

    return (
        <FormDialog
            onOpenChange={onClose}
            className="sm:max-w-[432px]"
            title={`Deactivate ${account.name}?`}
            description={account.email}
            back="Cancel"
            confirm="Deactivate account"
            danger
            processing={form.processing}
            onSubmit={() =>
                form.submit(deactivate(account.id), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(onClose),
                })
            }
        >
            <WhatHappens
                items={[
                    `${first} is signed out everywhere and cannot sign in again.`,
                    'Messages, files and history stay.',
                    'You can reactivate the account later.',
                ]}
            />
            <Field
                id="deactivate-reason"
                label="Reason (required)"
                hint="Kept in the audit log."
                error={form.errors.reason}
            >
                <textarea
                    id="deactivate-reason"
                    required
                    rows={2}
                    maxLength={500}
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                    aria-invalid={!!form.errors.reason}
                    className={inputClass}
                />
            </Field>
        </FormDialog>
    );
}

Accounts.layout = {
    breadcrumbs: [
        { title: 'Team', href: accountsPage() },
        { title: 'Accounts', href: accountsPage() },
    ],
};
