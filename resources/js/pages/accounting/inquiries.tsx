import { Head, Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Paging } from '@/components/staff/paging';
import { Select } from '@/components/staff/select';
import {
    Badge,
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    staffButton,
    TabCount,
    tabClass,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { inquiries as inquiriesPage } from '@/routes/accounting';
import { show } from '@/routes/accounting/inquiries';
import type {
    Option,
    Paging as PagingData,
    StatusBadge,
} from '@/types/marketing';

type Filters = {
    tab: string;
    q: string;
    payment: string | null;
    status: string | null;
};

type Row = {
    reference: string;
    title: string;
    client: string;
    status: StatusBadge;
    payment: StatusBadge | null;
    note: string | null;
    is_late: boolean;
    total: string;
    received: string;
    balance: string | null;
};

type Props = {
    filters: Filters;
    tabs: { value: string; label: string; count: number }[];
    payments: Option[];
    statuses: Option[];
    paging: PagingData;
    inquiries: Row[];
};

const link = ({ tab, q, payment, status }: Filters) =>
    inquiriesPage({
        query: {
            ...(tab === 'open' ? {} : { tab }),
            ...(q ? { q } : {}),
            ...(payment ? { payment } : {}),
            ...(status ? { status } : {}),
        },
    });

export default function Inquiries({
    filters,
    tabs,
    payments,
    statuses,
    paging,
    inquiries,
}: Props) {
    const [search, setSearch] = useState(filters.q);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const filter = (changes: Partial<Filters>) =>
        router.get(
            link({ ...filters, q: search, ...changes }).url,
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const payment = (row: Row) => (
        <>
            {row.is_late ? (
                <Badge label="Overdue" tone="rose" />
            ) : (
                row.payment && <Badge {...row.payment} />
            )}
            <span className="mt-1 block text-[13px] text-quiet">
                {row.note ?? row.status.label}
            </span>
        </>
    );

    return (
        <>
            <Head title="Inquiries" />
            <PageHead title="Inquiries">
                An inquiry appears here once the client approves the quotation.
                You can read everything and change only payments.
            </PageHead>

            <nav
                aria-label="Inquiries"
                className="-mx-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:gap-1 lg:border-b lg:border-neutral-200 lg:px-0"
            >
                {tabs.map((tab) => (
                    <Link
                        key={tab.value}
                        href={link({
                            tab: tab.value,
                            q: search,
                            payment: null,
                            status: null,
                        })}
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

            <div
                className={cn(
                    'grid gap-4 lg:my-6',
                    payments.length > 0
                        ? 'sm:grid-cols-2 lg:grid-cols-[1.6fr_1fr_1fr]'
                        : 'sm:grid-cols-2 lg:grid-cols-[2.6fr_1fr]',
                )}
            >
                <Field
                    id="search"
                    label="Search"
                    className={cn(
                        payments.length > 0 && 'max-lg:sm:col-span-2',
                    )}
                >
                    <span className="relative block">
                        <Search
                            aria-hidden={true}
                            className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2"
                        />
                        <input
                            id="search"
                            type="search"
                            value={search}
                            placeholder="Client, project or number"
                            onChange={(event) => {
                                const q = event.target.value;
                                setSearch(q);
                                clearTimeout(timer.current);
                                timer.current = setTimeout(
                                    () => filter({ q }),
                                    300,
                                );
                            }}
                            className={cn(inputClass, 'pl-10')}
                        />
                    </span>
                </Field>
                {payments.length > 0 && (
                    <Field id="payment" label="Payment">
                        <Select
                            id="payment"
                            value={filters.payment ?? ''}
                            onChange={(event) =>
                                filter({ payment: event.target.value || null })
                            }
                        >
                            <option value="">All payments</option>
                            {payments.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                )}
                <Field id="status" label="Status">
                    <Select
                        id="status"
                        value={filters.status ?? ''}
                        onChange={(event) =>
                            filter({ status: event.target.value || null })
                        }
                    >
                        <option value="">All statuses</option>
                        {statuses.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </Select>
                </Field>
            </div>

            <div
                id="inquiries"
                className="scroll-mt-20 rounded-md border border-neutral-200"
            >
                {inquiries.length === 0 ? (
                    <EmptyRow>
                        {filters.q || filters.payment || filters.status
                            ? 'No inquiry matches. Try another search or filter.'
                            : 'No inquiries here yet.'}
                    </EmptyRow>
                ) : (
                    <>
                        <table className="hidden w-full table-fixed border-collapse lg:table">
                            <thead>
                                <tr className="border-b border-neutral-200">
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[25%] pl-5')}
                                    >
                                        Inquiry
                                    </th>
                                    <th scope="col" className={thClass}>
                                        Payment
                                    </th>
                                    {['Total', 'Received', 'Balance'].map(
                                        (title) => (
                                            <th
                                                key={title}
                                                scope="col"
                                                className={cn(
                                                    thClass,
                                                    'w-[14%] text-right',
                                                )}
                                            >
                                                {title}
                                            </th>
                                        ),
                                    )}
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[11%]')}
                                    >
                                        <span className="sr-only">Open</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {inquiries.map((row) => (
                                    <tr key={row.reference}>
                                        <td className="py-3 pr-3 pl-5">
                                            <p className="truncate font-semibold">
                                                {row.title}
                                            </p>
                                            <p className="truncate text-[13px] text-quiet">
                                                {row.reference}, {row.client}
                                            </p>
                                        </td>
                                        <td className="p-3">{payment(row)}</td>
                                        <td className="p-3 text-right">
                                            {row.total}
                                        </td>
                                        <td className="p-3 text-right">
                                            {row.received}
                                        </td>
                                        <td className="p-3 text-right font-semibold">
                                            {row.balance ?? 'None'}
                                        </td>
                                        <td className="py-3 pr-5 pl-3 text-right">
                                            <Link
                                                href={show(row.reference)}
                                                aria-label={`Open ${row.reference}`}
                                                className={staffButton({
                                                    variant: 'outline',
                                                    size: 'tap',
                                                })}
                                            >
                                                Open
                                            </Link>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <ul className="divide-y divide-neutral-200 lg:hidden">
                            {inquiries.map((row) => (
                                <li key={row.reference}>
                                    <Link
                                        href={show(row.reference)}
                                        className="block p-4"
                                    >
                                        <span className="block font-semibold">
                                            {row.title}
                                        </span>
                                        <span className="block text-[13px] text-quiet">
                                            {row.reference}, {row.client}
                                        </span>
                                        <span className="mt-3 flex items-end justify-between gap-3">
                                            <span>{payment(row)}</span>
                                            <span className="text-right">
                                                <span className="block text-[13px] text-quiet">
                                                    {row.balance
                                                        ? 'Balance'
                                                        : 'Received'}
                                                </span>
                                                <span className="block font-semibold">
                                                    {row.balance ??
                                                        row.received}
                                                </span>
                                            </span>
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
            <div className="lg:mt-1 lg:[&>nav]:px-0">
                <Paging paging={paging} list="inquiries" />
            </div>
        </>
    );
}

Inquiries.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiriesPage() }],
};
