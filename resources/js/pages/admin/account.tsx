import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
    AdminGrid,
    CanList,
    Fact,
    firstName,
    SideCard,
} from '@/components/admin/ui';
import { ReasonDialog } from '@/components/staff/reason-dialog';
import { Select } from '@/components/staff/select';
import {
    ActionBar,
    Badge,
    Field,
    inputClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    accounts as accountsPage,
    people,
    roles as rolesPage,
} from '@/routes/admin';
import {
    deactivate,
    password,
    reactivate,
    show,
    update,
} from '@/routes/admin/accounts';
import type { AccountDetail, RoleOption } from '@/types/admin';

type Props = {
    account: AccountDetail;
    roles: RoleOption[];
    inquiries: {
        reference: string;
        title: string;
        client: string;
        as: string | null;
    }[];
    leads: number;
};

/** One staff account: their details, how they sign in, and closing it. */
export default function Account({ account, roles, inquiries, leads }: Props) {
    const form = useForm({
        name: account.name,
        email: account.email,
        phone: account.phone,
        role: account.role ?? '',
    });
    const role = roles.find((one) => one.value === form.data.role);
    const first = firstName(account.name);
    const [resetting, setResetting] = useState(false);

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Accounts', href: accountsPage().url },
                { title: account.name, href: show(account.id).url },
            ],
        });
    }, [account.id, account.name]);

    const save = (
        <StaffButton
            type="submit"
            form="account-form"
            disabled={form.processing || !form.isDirty}
            size="base"
        >
            Save changes
        </StaffButton>
    );

    return (
        <>
            <Head title={account.name} />
            <PageHead
                title={account.name}
                action={save}
                badge={
                    account.deactivated && (
                        <Badge label="Deactivated" tone="slate" />
                    )
                }
            >
                {account.role_label}
                {account.since && `, on the team since ${account.since}`}
            </PageHead>

            <AdminGrid
                side={
                    <>
                        {role && (
                            <SideCard
                                title={`What a ${role.label} can do`}
                                aside={
                                    <Link
                                        href={rolesPage({
                                            query: { role: role.value },
                                        })}
                                        className="font-semibold text-neutral-950 underline underline-offset-4"
                                    >
                                        See all roles
                                    </Link>
                                }
                            >
                                <CanList title="Permissions" items={role.can} />
                            </SideCard>
                        )}
                        <SideCard
                            title="Open inquiries"
                            aside={
                                <span className="font-bold">
                                    {inquiries.length}
                                </span>
                            }
                        >
                            {inquiries.length === 0 ? (
                                <p className="text-sm text-quiet">
                                    Not assigned to an open inquiry.
                                </p>
                            ) : (
                                <ul className="flex flex-col divide-y divide-neutral-100 text-sm">
                                    {inquiries.map((inquiry) => (
                                        <li
                                            key={inquiry.reference}
                                            className="flex justify-between gap-3 py-2"
                                        >
                                            <span className="font-semibold">
                                                {inquiry.reference}
                                            </span>
                                            <span className="truncate text-right text-quiet">
                                                {inquiry.client}
                                                {inquiry.as &&
                                                    `, ${inquiry.as}`}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {leads > 0 && (
                                <p className="text-sm">
                                    {first} also owns {leads} open{' '}
                                    {leads === 1 ? 'lead' : 'leads'}.
                                </p>
                            )}
                        </SideCard>
                    </>
                }
            >
                <Panel title="Details" boxed>
                    <form
                        id="account-form"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.submit(update(account.id), {
                                preserveScroll: true,
                                onSuccess: () => form.setDefaults(),
                            });
                        }}
                        className="grid gap-4 p-5 sm:grid-cols-2"
                    >
                        <Field
                            id="name"
                            label="Full name"
                            error={form.errors.name}
                        >
                            <input
                                id="name"
                                required
                                maxLength={255}
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                aria-invalid={!!form.errors.name}
                                className={inputClass}
                            />
                        </Field>
                        <Field
                            id="email"
                            label="Email"
                            error={form.errors.email}
                        >
                            <input
                                id="email"
                                type="email"
                                required
                                maxLength={255}
                                value={form.data.email}
                                onChange={(event) =>
                                    form.setData('email', event.target.value)
                                }
                                aria-invalid={!!form.errors.email}
                                className={inputClass}
                            />
                        </Field>
                        <Field
                            id="phone"
                            label="Cell phone"
                            optional
                            error={form.errors.phone}
                        >
                            <input
                                id="phone"
                                type="tel"
                                maxLength={30}
                                value={form.data.phone}
                                onChange={(event) =>
                                    form.setData('phone', event.target.value)
                                }
                                aria-invalid={!!form.errors.phone}
                                className={inputClass}
                            />
                        </Field>
                        <Field id="role" label="Role" error={form.errors.role}>
                            <Select
                                id="role"
                                required
                                value={form.data.role}
                                onChange={(event) =>
                                    form.setData('role', event.target.value)
                                }
                                aria-invalid={!!form.errors.role}
                            >
                                {roles.map((one) => (
                                    <option key={one.value} value={one.value}>
                                        {one.label}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                        {form.data.role !== account.role &&
                            inquiries.length > 0 && (
                                <p className="text-sm text-amber-800 sm:col-span-2">
                                    {first} stays on {inquiries.length} open{' '}
                                    {inquiries.length === 1
                                        ? 'inquiry'
                                        : 'inquiries'}{' '}
                                    until you replace them in Leads and staff.
                                </p>
                            )}
                    </form>
                </Panel>

                <Panel title="Signing in" boxed>
                    <div className="flex flex-col gap-4 p-5">
                        <dl>
                            <Fact label="Email">
                                {account.verified
                                    ? 'Verified'
                                    : 'Not verified yet'}
                            </Fact>
                            <Fact label="Two-factor">
                                {account.two_factor ? 'On' : 'Off'}
                            </Fact>
                            <Fact label="Last sign-in">
                                {account.last_sign_in ?? 'Not signed in yet'}
                            </Fact>
                            <Fact label="Password">{account.password}</Fact>
                        </dl>
                        <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                            <StaffButton
                                variant="outline"
                                onClick={() => setResetting(true)}
                                disabled={account.deactivated !== null}
                            >
                                Reset password
                            </StaffButton>
                            <p className="text-[13px] text-quiet">
                                {first} gets a new temporary password and must
                                change it.
                            </p>
                        </div>
                    </div>
                </Panel>

                {account.deactivated ? (
                    <Panel title="This account is deactivated" boxed>
                        <div className="flex flex-col gap-3 p-5 text-sm">
                            <p>
                                Since {account.deactivated.on}
                                {account.deactivated.by &&
                                    `, by ${account.deactivated.by}`}
                                .
                                {account.deactivated.reason &&
                                    ` ${account.deactivated.reason}`}
                            </p>
                            <div>
                                <StaffButton
                                    variant="outline"
                                    onClick={() =>
                                        router.post(
                                            reactivate(account.id).url,
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Reactivate account
                                </StaffButton>
                            </div>
                        </div>
                    </Panel>
                ) : (
                    !account.is_me && (
                        <Panel title="Deactivate this account" boxed>
                            <div className="flex flex-col gap-3 p-5 text-sm">
                                <p>
                                    {first} loses access immediately. Their
                                    messages, files and history stay.
                                </p>
                                {inquiries.length > 0 && (
                                    <p className="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-amber-800">
                                        {first} is on {inquiries.length} open{' '}
                                        {inquiries.length === 1
                                            ? 'inquiry'
                                            : 'inquiries'}
                                        . Choose someone else for{' '}
                                        {inquiries.length === 1 ? 'it' : 'them'}{' '}
                                        first.{' '}
                                        <Link
                                            href={people()}
                                            className="font-semibold underline underline-offset-4"
                                        >
                                            Replace {first}
                                        </Link>
                                    </p>
                                )}
                                <div>
                                    <ReasonDialog
                                        trigger={
                                            <button
                                                type="button"
                                                className={staffButton({
                                                    variant: 'danger',
                                                })}
                                            >
                                                Deactivate account
                                            </button>
                                        }
                                        title={`Deactivate ${account.name}?`}
                                        description={`${first} is signed out everywhere and cannot sign in again until an Administrator reactivates the account.`}
                                        label="Reason"
                                        confirm="Deactivate account"
                                        action={{
                                            url: deactivate(account.id).url,
                                            method: 'post',
                                        }}
                                    />
                                </div>
                            </div>
                        </Panel>
                    )
                )}
            </AdminGrid>

            <ActionBar>{save}</ActionBar>

            <ResetPassword
                account={account}
                open={resetting}
                onOpenChange={setResetting}
            />
        </>
    );
}

function ResetPassword({
    account,
    open,
    onOpenChange,
}: {
    account: AccountDetail;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({ password: '' });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="bg-white text-neutral-950 scheme-light">
                <DialogTitle className="font-display text-xl">
                    Reset {firstName(account.name)}’s password
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    They are signed out everywhere, and choose their own
                    password when they sign in with this one.
                </DialogDescription>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(password(account.id), {
                            preserveScroll: true,
                            onSuccess: () => {
                                form.reset();
                                onOpenChange(false);
                            },
                        });
                    }}
                    className="flex flex-col gap-4"
                >
                    <Field
                        id="temporary-password"
                        label="Temporary password"
                        error={form.errors.password}
                    >
                        <input
                            id="temporary-password"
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
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <StaffButton
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Back
                        </StaffButton>
                        <StaffButton type="submit" disabled={form.processing}>
                            Reset password
                        </StaffButton>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

Account.layout = {
    breadcrumbs: [{ title: 'Accounts', href: accountsPage() }],
};
