import { Head, Link, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Search, UserCheck, UserX } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    RowMenu,
    ViewButton,
    ViewDialog,
    ViewItem,
    ViewSection,
} from '@/components/staff/row-actions';
import {
    ActionBar,
    Badge,
    dialogClass,
    dialogTitleClass,
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    StaffButton,
    TabCount,
    tabClass,
    thClass,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { installers as installersPage } from '@/routes/installation';
import { store, update } from '@/routes/installation/installers';
import type { InstallerRow } from '@/types/installation';

type Filters = { tab: string; q: string };

type Props = {
    filters: Filters;
    tabs: { value: string; label: string; count: number }[];
    installers: InstallerRow[];
};

const link = ({ tab, q }: Filters) =>
    installersPage({
        query: { ...(tab === 'active' ? {} : { tab }), ...(q ? { q } : {}) },
    });

/** The people the Installation Coordinator can assign. They do not sign in. */
export default function Installers({ filters, tabs, installers }: Props) {
    const [search, setSearch] = useState(filters.q);
    const [adding, setAdding] = useState(false);
    const [editing, setEditing] = useState<InstallerRow | null>(null);
    const [viewing, setViewing] = useState<InstallerRow | null>(null);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const setActive = (row: InstallerRow, active: boolean) =>
        router.patch(
            update(row.id),
            { name: row.name, phone: row.phone, active },
            { preserveScroll: true },
        );

    const menu = (row: InstallerRow) => (
        <RowMenu name={row.name}>
            <DropdownMenuItem onSelect={() => setEditing(row)}>
                <Pencil aria-hidden={true} className="size-4" />
                Edit details
            </DropdownMenuItem>
            {row.active ? (
                <DropdownMenuItem onSelect={() => setActive(row, false)}>
                    <UserX aria-hidden={true} className="size-4" />
                    Stop assigning
                </DropdownMenuItem>
            ) : (
                <DropdownMenuItem onSelect={() => setActive(row, true)}>
                    <UserCheck aria-hidden={true} className="size-4" />
                    Assign again
                </DropdownMenuItem>
            )}
        </RowMenu>
    );

    const addButton = (size: 'base' | 'bar') => (
        <StaffButton size={size} onClick={() => setAdding(true)}>
            <Plus aria-hidden={true} className="size-4" />
            Add installer
        </StaffButton>
    );

    return (
        <>
            <Head title="Installers" />
            <PageHead title="Installers" action={addButton('base')}>
                The people you can assign to a project. They do not sign in.
            </PageHead>

            <nav
                aria-label="Installers"
                className="-mx-4 mt-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:mt-0 lg:gap-1 lg:border-b lg:border-neutral-200 lg:px-0"
            >
                {tabs.map((tab) => (
                    <Link
                        key={tab.value}
                        href={link({ tab: tab.value, q: search })}
                        preserveState
                        preserveScroll
                        aria-current={
                            tab.value === filters.tab ? 'page' : undefined
                        }
                        className={tabClass(tab.value === filters.tab)}
                    >
                        {tab.label}
                        <TabCount count={tab.count} />
                    </Link>
                ))}
            </nav>

            <div className="my-4 lg:my-6 lg:max-w-xl">
                <Field id="search" label="Search">
                    <span className="relative block">
                        <Search
                            aria-hidden={true}
                            className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2"
                        />
                        <input
                            id="search"
                            type="search"
                            value={search}
                            placeholder="Name"
                            onChange={(event) => {
                                const q = event.target.value;
                                setSearch(q);
                                clearTimeout(timer.current);
                                timer.current = setTimeout(
                                    () =>
                                        router.get(
                                            link({ ...filters, q }).url,
                                            {},
                                            {
                                                preserveState: true,
                                                preserveScroll: true,
                                                replace: true,
                                            },
                                        ),
                                    300,
                                );
                            }}
                            className={cn(inputClass, 'pl-10')}
                        />
                    </span>
                </Field>
            </div>

            <div className="mb-28 rounded-md border border-neutral-200 lg:mb-0">
                {installers.length === 0 ? (
                    <EmptyRow>
                        {filters.q
                            ? 'No installer matches. Try another name.'
                            : filters.tab === 'active'
                              ? 'No installers yet. Add the first one.'
                              : 'Everyone still works with us.'}
                    </EmptyRow>
                ) : (
                    <>
                        <table className="hidden w-full table-fixed border-collapse lg:table">
                            <thead>
                                <tr className="border-b border-neutral-200">
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[26%] pl-5')}
                                    >
                                        Installer
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[24%]')}
                                    >
                                        Free
                                    </th>
                                    <th scope="col" className={thClass}>
                                        Booked on
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-28')}
                                    >
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {installers.map((row) => (
                                    <tr key={row.id}>
                                        <td className="py-3 pr-3 pl-5">
                                            <p className="truncate font-semibold">
                                                {row.name}
                                            </p>
                                            <p className="text-[13px] text-quiet">
                                                {row.phone_display}
                                            </p>
                                        </td>
                                        <td className="p-3 text-sm">
                                            {row.working ? (
                                                `On ${row.working}`
                                            ) : (
                                                <span className="text-quiet">
                                                    {row.next_free ??
                                                        'Not assigned anymore'}
                                                </span>
                                            )}
                                        </td>
                                        <td className="p-3 text-sm">
                                            {row.bookings.length === 0 ? (
                                                <span className="text-quiet">
                                                    Nothing booked
                                                </span>
                                            ) : (
                                                row.bookings.map((booking) => (
                                                    <span
                                                        key={`${booking.reference}-${booking.project}`}
                                                        className="block truncate"
                                                    >
                                                        {booking.reference},{' '}
                                                        {booking.project}
                                                        <span className="text-quiet">
                                                            , {booking.when}
                                                        </span>
                                                    </span>
                                                ))
                                            )}
                                        </td>
                                        <td className="py-1 pr-3">
                                            <span className="flex justify-end">
                                                <ViewButton
                                                    name={row.name}
                                                    onClick={() =>
                                                        setViewing(row)
                                                    }
                                                />
                                                {menu(row)}
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <ul className="divide-y divide-neutral-200 lg:hidden">
                            {installers.map((row) => (
                                <li
                                    key={row.id}
                                    className="flex items-start gap-2 py-3 pr-2 pl-4"
                                >
                                    <button
                                        type="button"
                                        onClick={() => setViewing(row)}
                                        className="min-w-0 flex-1 cursor-pointer text-left"
                                    >
                                        <span className="block font-semibold">
                                            {row.name}
                                        </span>
                                        <span className="block text-[13px] text-quiet">
                                            {row.phone_display}
                                        </span>
                                        <span className="mt-1 block text-[13px]">
                                            {row.working
                                                ? `Working on ${row.working}`
                                                : (row.next_free ??
                                                  'Not assigned anymore')}
                                        </span>
                                    </button>
                                    {menu(row)}
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>

            <ActionBar>{addButton('bar')}</ActionBar>

            <InstallerForm open={adding} onOpenChange={setAdding} />
            {editing && (
                <InstallerForm
                    key={editing.id}
                    installer={editing}
                    open
                    onOpenChange={(open) => !open && setEditing(null)}
                />
            )}
            {viewing && (
                <ViewDialog
                    open
                    onOpenChange={(open) => !open && setViewing(null)}
                    title={viewing.name}
                    badge={
                        viewing.active ? (
                            <Badge label="Working with us" tone="green" />
                        ) : (
                            <Badge label="Not anymore" tone="slate" />
                        )
                    }
                    description={viewing.phone_display}
                    footer={
                        <StaffButton
                            variant="outline"
                            onClick={() => {
                                setEditing(viewing);
                                setViewing(null);
                            }}
                        >
                            Edit details
                        </StaffButton>
                    }
                >
                    <ViewSection
                        title="Booked on"
                        aside={viewing.next_free ?? undefined}
                    >
                        {viewing.bookings.length === 0 ? (
                            <p className="text-quiet">Nothing booked.</p>
                        ) : (
                            viewing.bookings.map((booking) => (
                                <ViewItem
                                    key={`${booking.reference}-${booking.project}`}
                                    title={`${booking.reference}, ${booking.project}`}
                                    text={
                                        booking.lead
                                            ? `${booking.when}. Lead installer`
                                            : booking.when
                                    }
                                />
                            ))
                        )}
                    </ViewSection>
                </ViewDialog>
            )}
        </>
    );
}

Installers.layout = {
    breadcrumbs: [{ title: 'Installers', href: installersPage() }],
};

/** Adds an installer, or changes one's details. */
function InstallerForm({
    installer,
    open,
    onOpenChange,
}: {
    installer?: InstallerRow;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        name: installer?.name ?? '',
        phone: installer?.phone_display ?? '',
        ...(installer ? { active: installer.active } : {}),
    });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className={dialogClass}>
                <DialogTitle className={dialogTitleClass}>
                    {installer ? `Edit ${installer.name}` : 'Add installer'}
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    Installers have no login. You assign them to projects.
                </DialogDescription>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(
                            installer ? update(installer.id) : store(),
                            {
                                preserveScroll: true,
                                onSuccess: () => {
                                    onOpenChange(false);
                                    form.reset();
                                },
                            },
                        );
                    }}
                    className="flex flex-col gap-4"
                >
                    <Field
                        id="installer-name"
                        label="Full name"
                        error={form.errors.name}
                    >
                        <input
                            id="installer-name"
                            required
                            maxLength={120}
                            autoComplete="off"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            aria-invalid={!!form.errors.name}
                            className={inputClass}
                        />
                    </Field>
                    <Field
                        id="installer-phone"
                        label="Cell phone"
                        error={form.errors.phone}
                    >
                        <input
                            id="installer-phone"
                            type="tel"
                            required
                            maxLength={30}
                            autoComplete="off"
                            placeholder="0917 555 0181"
                            value={form.data.phone}
                            onChange={(event) =>
                                form.setData('phone', event.target.value)
                            }
                            aria-invalid={!!form.errors.phone}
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
                        <StaffButton
                            type="submit"
                            disabled={form.processing}
                            className={cn(
                                form.processing && 'pointer-events-none',
                            )}
                        >
                            {installer ? 'Save changes' : 'Add installer'}
                        </StaffButton>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
