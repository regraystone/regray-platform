import { Head, Link, router } from '@inertiajs/react';
import { Eye, Pencil, Plus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ViewWindow } from '@/components/admin/view-window';
import { InquiryFilters, Options } from '@/components/staff/inquiry-table';
import {
    ActiveLabel,
    ActiveWindow,
    InstallerForm,
} from '@/components/staff/installer-windows';
import {
    dangerItem,
    iconButton,
    RowMenu,
    ViewButton,
} from '@/components/staff/row-actions';
import {
    ActionBar,
    Badge,
    EmptyRow,
    PageHead,
    StaffButton,
    thClass,
} from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useIsAdministrator } from '@/hooks/use-mine';
import { cn } from '@/lib/utils';
import { installers as installersPage } from '@/routes/installation';
import { show } from '@/routes/installation/installers';
import type { InstallerRow } from '@/types/installation';

type Filters = { q: string; status: string; sort: string };

type Props = { filters: Filters; installers: InstallerRow[] };

const statuses = [
    { value: 'active', label: 'Active' },
    { value: 'inactive', label: 'Inactive' },
];

const sorts = [
    { value: 'name', label: 'Name' },
    { value: 'newest', label: 'Newest first' },
];

const columns: [string, string][] = [
    ['Installer', 'w-[19%]'],
    ['Contact', 'w-[14%]'],
    ['Availability', 'w-[13%]'],
    ['Booked on', ''],
    ['Next free', 'w-[17%]'],
    ['Actions', 'w-[12%]'],
];

/** The people the Installation Coordinator can assign. They do not sign in. */
export default function Installers({ filters, installers }: Props) {
    const [search, setSearch] = useState(filters.q);
    const [opened, setOpened] = useState<{
        window: 'view' | 'edit' | 'active';
        installer: InstallerRow;
    } | null>(null);
    const isAdministrator = useIsAdministrator();
    const [isAdding, setIsAdding] = useState(false);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const filter = (changes: Partial<Filters>) => {
        const next = { ...filters, q: search, ...changes };

        router.get(
            installersPage({
                query: {
                    ...(next.q ? { q: next.q } : {}),
                    ...(next.status === 'inactive'
                        ? { status: next.status }
                        : {}),
                    ...(next.sort === 'newest' ? { sort: next.sort } : {}),
                },
            }).url,
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const find = (q: string) => {
        setSearch(q);
        clearTimeout(timer.current);
        timer.current = setTimeout(() => filter({ q }), 300);
    };

    const menu = (installer: InstallerRow) => (
        <RowMenu name={installer.name}>
            <DropdownMenuItem
                onSelect={() => setOpened({ window: 'edit', installer })}
            >
                <Pencil aria-hidden={true} /> Edit details
            </DropdownMenuItem>
            <DropdownMenuItem
                onSelect={() => setOpened({ window: 'active', installer })}
                className={installer.active ? dangerItem : undefined}
            >
                <ActiveLabel active={installer.active} />
            </DropdownMenuItem>
        </RowMenu>
    );

    const addButton = (size: 'base' | 'bar') => (
        <StaffButton size={size} onClick={() => setIsAdding(true)}>
            <Plus aria-hidden={true} className="size-4" />
            Add installer
        </StaffButton>
    );

    const close = (open: boolean) => !open && setOpened(null);

    return (
        <>
            <Head title="Installers" />
            <PageHead title="Installers" action={addButton('base')}>
                The people you can assign to an inquiry. They do not sign in.
            </PageHead>

            <InquiryFilters
                label="Search installers"
                search={search}
                onSearch={find}
                status={filters.status}
                onStatus={(status) => filter({ status: status ?? 'active' })}
                statuses={<Options options={statuses} />}
                allLabel={null}
                sort={filters.sort}
                sorts={sorts}
                onSort={(sort) => filter({ sort })}
            />

            <div className="mb-28 rounded-md border border-neutral-200 max-lg:mt-4 lg:mb-0">
                {installers.length === 0 ? (
                    <EmptyRow>
                        {filters.q
                            ? 'No installer matches. Try another name.'
                            : filters.status === 'active'
                              ? 'No installers yet. Add the first one.'
                              : 'No inactive installers.'}
                    </EmptyRow>
                ) : (
                    <>
                        <div className="hidden overflow-x-auto lg:block">
                            <table className="w-full min-w-[960px] table-fixed border-collapse">
                                <thead>
                                    <tr className="border-b border-neutral-200">
                                        {columns.map(([name, width]) => (
                                            <th
                                                key={name}
                                                scope="col"
                                                className={cn(
                                                    thClass,
                                                    'whitespace-nowrap first:pl-5 last:pr-5 last:text-right',
                                                    width,
                                                )}
                                            >
                                                {name}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-neutral-200">
                                    {installers.map((row) => (
                                        <tr key={row.id}>
                                            <th
                                                scope="row"
                                                className="py-3 pr-3 pl-5 text-left font-semibold"
                                            >
                                                <Link
                                                    href={show(row.id)}
                                                    className="hover:underline"
                                                >
                                                    {row.name}
                                                </Link>
                                            </th>
                                            <td className="p-3 whitespace-nowrap">
                                                {row.phone_display ?? <None />}
                                            </td>
                                            <td className="p-3">
                                                <Badge {...row.availability} />
                                            </td>
                                            <td className="p-3">
                                                {row.booked_on ? (
                                                    <>
                                                        <p className="truncate font-semibold">
                                                            {
                                                                row.booked_on
                                                                    .title
                                                            }
                                                        </p>
                                                        <p className="truncate text-[13px] text-quiet">
                                                            {row.booked_on.note}
                                                        </p>
                                                    </>
                                                ) : (
                                                    <span className="text-quiet">
                                                        Nothing booked
                                                    </span>
                                                )}
                                            </td>
                                            <td className="p-3">
                                                {row.next_free ?? <None />}
                                            </td>
                                            <td className="py-3 pr-5 pl-3">
                                                <div className="flex justify-end">
                                                    {isAdministrator ? (
                                                        <ViewButton
                                                            name={row.name}
                                                            onClick={() =>
                                                                setOpened({
                                                                    window: 'view',
                                                                    installer:
                                                                        row,
                                                                })
                                                            }
                                                        />
                                                    ) : (
                                                        <Link
                                                            href={show(row.id)}
                                                            aria-label={`View ${row.name}`}
                                                            className={
                                                                iconButton
                                                            }
                                                        >
                                                            <Eye
                                                                aria-hidden={
                                                                    true
                                                                }
                                                                className="size-4"
                                                            />
                                                        </Link>
                                                    )}
                                                    {menu(row)}
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <ul className="divide-y divide-neutral-200 lg:hidden">
                            {installers.map((row) => (
                                <li
                                    key={row.id}
                                    className="flex items-center gap-1 py-3 pr-1 pl-4"
                                >
                                    <Link
                                        href={show(row.id)}
                                        className="min-w-0 flex-1"
                                    >
                                        <span className="flex flex-wrap items-center gap-2 font-semibold">
                                            {row.name}
                                            <Badge {...row.availability} />
                                        </span>
                                        <span className="block text-[13px] text-quiet">
                                            {row.phone_display}
                                        </span>
                                        <span className="block text-[13px] break-words">
                                            {row.booked_on?.title ??
                                                'Nothing booked'}
                                        </span>
                                    </Link>
                                    {menu(row)}
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>

            <ActionBar>{addButton('bar')}</ActionBar>

            <InstallerForm open={isAdding} onOpenChange={setIsAdding} />
            {opened?.window === 'view' && (
                <ViewWindow
                    title={opened.installer.name}
                    description={opened.installer.phone_display ?? undefined}
                    onClose={() => setOpened(null)}
                    rows={[
                        [
                            'Availability',
                            <Badge
                                key="availability"
                                {...opened.installer.availability}
                            />,
                        ],
                        [
                            'Booked on',
                            opened.installer.work.length === 0
                                ? 'Nothing booked'
                                : opened.installer.work.map((one) => (
                                      <span
                                          key={one.reference}
                                          className="block"
                                      >
                                          {one.reference}, {one.title},{' '}
                                          {one.when}
                                      </span>
                                  )),
                        ],
                        ['Next free', opened.installer.next_free],
                    ]}
                />
            )}
            {opened?.window === 'edit' && (
                <InstallerForm
                    installer={opened.installer}
                    open
                    onOpenChange={close}
                />
            )}
            {opened?.window === 'active' && (
                <ActiveWindow
                    installer={opened.installer}
                    open
                    onOpenChange={close}
                />
            )}
        </>
    );
}

function None() {
    return <span className="text-quiet">—</span>;
}

Installers.layout = {
    breadcrumbs: [{ title: 'Installers', href: installersPage() }],
};
