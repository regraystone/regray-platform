import { Head, Link, router } from '@inertiajs/react';
import { Bell, FilePlus, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ClaimButton } from '@/components/staff/claim-button';
import { Select } from '@/components/staff/select';
import { ShowMore } from '@/components/staff/show-more';
import {
    ActionBar,
    Badge,
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    staffButton,
    tabClass,
    TabCount,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { inquiries as inquiriesPage, leads } from '@/routes/marketing';
import { create, show } from '@/routes/marketing/inquiries';
import type {
    Option,
    StaffOption,
    StatusBadge,
    UnclaimedLead,
} from '@/types/marketing';

type Tab = 'open' | 'completed' | 'cancelled';

type Row = {
    reference: string;
    title: string;
    client: string;
    status: StatusBadge;
    sales: string | null;
    sent: string;
    can_qualify: boolean;
};

type Filters = { q: string; status: string | null; sales: number | null };

type Props = {
    unclaimed: (UnclaimedLead & { reference: string })[];
    tab: Tab;
    counts: Record<Tab, number>;
    filters: Filters;
    statuses: Option[];
    salesPeople: StaffOption[];
    total: number;
    inquiries: Row[];
};

const tabs: [Tab, string][] = [
    ['open', 'Open'],
    ['completed', 'Completed'],
    ['cancelled', 'Cancelled'],
];

export default function Inquiries({
    unclaimed,
    tab,
    counts,
    filters,
    statuses,
    salesPeople,
    total,
    inquiries,
}: Props) {
    const [search, setSearch] = useState(filters.q);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const filter = (changes: Partial<Filters>) => {
        const next = { ...filters, q: search, ...changes };

        router.get(
            inquiriesPage({
                query: {
                    ...(tab === 'open' ? {} : { tab }),
                    ...(next.q ? { q: next.q } : {}),
                    ...(next.status ? { status: next.status } : {}),
                    ...(next.sales ? { sales: next.sales } : {}),
                },
            }).url,
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const searchInput = (id: string, className: string) => (
        <input
            id={id}
            type="search"
            value={search}
            placeholder={id === 'search-phone' ? 'Search inquiries' : undefined}
            aria-label="Search inquiries"
            onChange={(event) => {
                const q = event.target.value;
                setSearch(q);
                clearTimeout(timer.current);
                timer.current = setTimeout(() => filter({ q }), 300);
            }}
            className={cn(inputClass, className)}
        />
    );

    const action = (row: Row) => (
        <Link
            href={
                row.can_qualify
                    ? leads({ query: { inquiry: row.reference } })
                    : show(row.reference)
            }
            className={staffButton({
                variant: row.can_qualify ? 'solid' : 'outline',
                size: 'tap',
                className: 'lg:min-h-10',
            })}
        >
            {row.can_qualify ? 'Qualify' : 'Open'}
            <span className="sr-only">, {row.title}</span>
        </Link>
    );

    const record = (
        <>
            <FilePlus aria-hidden={true} className="size-4" />
            Record an inquiry
        </>
    );

    const filtered = Boolean(filters.q || filters.status || filters.sales);

    return (
        <>
            <Head title="Inquiries" />
            <PageHead
                title="Inquiries"
                action={
                    <Link href={create()} className={staffButton()}>
                        {record}
                    </Link>
                }
            >
                <span className="lg:hidden">From the leads you own.</span>
                <span className="hidden lg:inline">
                    Inquiries from the leads you own, from first request to
                    completion.
                </span>
            </PageHead>

            {unclaimed.length > 0 && (
                <ul className="flex flex-col gap-3 lg:mb-6">
                    {unclaimed.map((lead) => (
                        <li
                            key={lead.id}
                            className="flex flex-col gap-3 rounded-md border border-amber-200 bg-amber-50 p-4 text-amber-800 lg:flex-row lg:items-center lg:gap-3 lg:py-3.5"
                        >
                            <Bell
                                aria-hidden={true}
                                className="hidden size-5 shrink-0 lg:block"
                            />
                            <p className="flex-1">
                                <Link
                                    href={show(lead.reference)}
                                    className="font-bold hover:underline"
                                >
                                    {lead.name} sent an inquiry {lead.since}.
                                </Link>{' '}
                                {lead.detail} Nobody has claimed it.
                            </p>
                            <ClaimButton
                                leadId={lead.id}
                                name={lead.name}
                                size="tap"
                                className="max-lg:min-h-12 max-lg:text-sm"
                            />
                        </li>
                    ))}
                </ul>
            )}

            <div className="relative lg:hidden">
                <Search
                    aria-hidden={true}
                    className="absolute top-4 left-3.5 size-4"
                />
                {searchInput('search-phone', 'min-h-12 pl-10')}
            </div>

            <nav
                aria-label="Inquiries by stage"
                className="flex gap-2 overflow-x-auto lg:gap-1 lg:border-b lg:border-neutral-200"
            >
                {tabs.map(([key, label]) => (
                    <Link
                        key={key}
                        href={inquiriesPage({
                            query: key === 'open' ? {} : { tab: key },
                        })}
                        onSuccess={() => setSearch('')}
                        preserveScroll
                        preserveState
                        aria-current={tab === key ? 'page' : undefined}
                        className={tabClass(tab === key)}
                    >
                        {label}
                        <TabCount count={counts[key]} />
                    </Link>
                ))}
            </nav>

            <div className="my-6 hidden grid-cols-[5fr_3fr_3fr] gap-4 lg:grid">
                <Field id="search" label="Search">
                    {searchInput('search', '')}
                </Field>
                <Field id="status" label="Status">
                    <Select
                        id="status"
                        disabled={tab !== 'open'}
                        value={filters.status ?? ''}
                        onChange={(event) =>
                            filter({ status: event.target.value || null })
                        }
                    >
                        <option value="">All statuses</option>
                        {statuses.map((status) => (
                            <option key={status.value} value={status.value}>
                                {status.label}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field id="sales" label="Sales person">
                    <Select
                        id="sales"
                        value={filters.sales ?? ''}
                        onChange={(event) =>
                            filter({
                                sales: Number(event.target.value) || null,
                            })
                        }
                    >
                        <option value="">Everyone</option>
                        {salesPeople.map((person) => (
                            <option key={person.id} value={person.id}>
                                {person.name}
                            </option>
                        ))}
                    </Select>
                </Field>
            </div>

            <div className="rounded-md border border-neutral-200">
                {inquiries.length === 0 ? (
                    <EmptyRow>
                        {filtered
                            ? 'No inquiry matches. Try another search or filter.'
                            : tab === 'open'
                              ? 'No open inquiries. Claim a lead, or record one for a client.'
                              : `No ${tab} inquiries yet.`}
                    </EmptyRow>
                ) : (
                    <>
                        <table className="hidden w-full table-fixed border-collapse lg:table">
                            <thead>
                                <tr className="border-b border-neutral-200">
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[34%] pl-5')}
                                    >
                                        Inquiry
                                    </th>
                                    <th scope="col" className={thClass}>
                                        Status
                                    </th>
                                    <th scope="col" className={thClass}>
                                        Sales
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[14%]')}
                                    >
                                        Sent
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[12%]')}
                                    >
                                        <span className="sr-only">Action</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {inquiries.map((row) => (
                                    <tr key={row.reference}>
                                        <td className="py-3 pr-3 pl-5">
                                            <Link
                                                href={show(row.reference)}
                                                className="block truncate font-semibold hover:underline"
                                            >
                                                {row.title}
                                            </Link>
                                            <p className="truncate text-[13px] text-quiet">
                                                {row.reference}, {row.client}
                                            </p>
                                        </td>
                                        <td className="p-3">
                                            <Badge {...row.status} />
                                        </td>
                                        <td
                                            className={cn(
                                                'p-3',
                                                !row.sales &&
                                                    'text-[13px] text-quiet',
                                            )}
                                        >
                                            {row.sales ?? 'Not assigned yet'}
                                        </td>
                                        <td className="p-3">{row.sent}</td>
                                        <td className="py-3 pr-5 pl-3 text-right">
                                            {action(row)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <ul className="divide-y divide-neutral-200 lg:hidden">
                            {inquiries.map((row) => (
                                <li
                                    key={row.reference}
                                    className="flex flex-col gap-2 p-4 py-3.5"
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <Link
                                                href={show(row.reference)}
                                                className="font-semibold"
                                            >
                                                {row.title}
                                            </Link>
                                            <p className="text-[13px] text-quiet">
                                                {row.reference}, {row.client}
                                            </p>
                                        </div>
                                        <Badge {...row.status} />
                                    </div>
                                    <div className="flex items-center justify-between gap-3">
                                        <p className="text-[13px] text-quiet">
                                            Sent {row.sent}.{' '}
                                            {row.sales ?? 'No sales person yet'}
                                        </p>
                                        {action(row)}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
            <div className="lg:mt-1 lg:[&>div]:px-0">
                <ShowMore shown={inquiries.length} total={total} />
            </div>

            <ActionBar>
                <Link href={create()} className={staffButton({ size: 'bar' })}>
                    {record}
                </Link>
            </ActionBar>
        </>
    );
}

Inquiries.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiriesPage() }],
};
