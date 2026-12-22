import { Head, Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Paging } from '@/components/staff/paging';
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
import { inquiries as inquiriesPage } from '@/routes/records';
import { show as checkPage } from '@/routes/records/checks';
import { show } from '@/routes/records/inquiries';
import type { Paging as PagingData, StatusBadge } from '@/types/marketing';

type Filters = { tab: string; q: string };

type Row = {
    reference: string;
    title: string;
    client: string;
    status: StatusBadge;
    payment: StatusBadge | null;
    total: string;
    checked: { by: string; when: string } | null;
    waiting: boolean;
};

type Props = {
    filters: Filters;
    tabs: { value: string; label: string; count: number }[];
    paging: PagingData;
    inquiries: Row[];
};

const link = ({ tab, q }: Filters) =>
    inquiriesPage({
        query: { ...(tab === 'waiting' ? {} : { tab }), ...(q ? { q } : {}) },
    });

export default function Inquiries({ filters, tabs, paging, inquiries }: Props) {
    const [search, setSearch] = useState(filters.q);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const check = (row: Row) =>
        row.checked ? (
            <>
                <span className="block">Checked {row.checked.when}</span>
                <span className="block text-[13px] text-quiet">
                    {row.checked.by}
                </span>
            </>
        ) : (
            <span className={row.waiting ? 'font-semibold' : 'text-quiet'}>
                {row.waiting ? 'Waiting for your check' : 'Not checked'}
            </span>
        );

    return (
        <>
            <Head title="Inquiries" />
            <PageHead title="Inquiries">
                An inquiry appears here once its initial payment is in. You can
                read everything and change nothing.
            </PageHead>

            <nav
                aria-label="Inquiries"
                className="-mx-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:gap-1 lg:border-b lg:border-neutral-200 lg:px-0"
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
                            placeholder="Client, project or number"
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

            <div
                id="inquiries"
                className="scroll-mt-20 rounded-md border border-neutral-200"
            >
                {inquiries.length === 0 ? (
                    <EmptyRow>
                        {filters.q
                            ? 'No inquiry matches. Try another search.'
                            : filters.tab === 'waiting'
                              ? 'No orders wait for your check.'
                              : 'No inquiries here yet.'}
                    </EmptyRow>
                ) : (
                    <>
                        <table className="hidden w-full table-fixed border-collapse lg:table">
                            <thead>
                                <tr className="border-b border-neutral-200">
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[30%] pl-5')}
                                    >
                                        Inquiry
                                    </th>
                                    <th scope="col" className={thClass}>
                                        Status
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(
                                            thClass,
                                            'w-[15%] text-right',
                                        )}
                                    >
                                        Total
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[22%]')}
                                    >
                                        Order check
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[12%]')}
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
                                        <td className="p-3">
                                            <span className="flex flex-wrap gap-1.5">
                                                <Badge {...row.status} />
                                                {/* Once past the check, the status no longer says it. */}
                                                {row.payment &&
                                                    row.payment.label !==
                                                        row.status.label && (
                                                        <Badge
                                                            {...row.payment}
                                                        />
                                                    )}
                                            </span>
                                        </td>
                                        <td className="p-3 text-right">
                                            {row.total}
                                        </td>
                                        <td className="p-3">{check(row)}</td>
                                        <td className="py-3 pr-5 pl-3 text-right">
                                            <Link
                                                href={
                                                    row.waiting
                                                        ? checkPage(
                                                              row.reference,
                                                          )
                                                        : show(row.reference)
                                                }
                                                aria-label={`${row.waiting ? 'Check' : 'Open'} ${row.reference}`}
                                                className={staffButton({
                                                    variant: row.waiting
                                                        ? 'solid'
                                                        : 'outline',
                                                    size: 'tap',
                                                })}
                                            >
                                                {row.waiting ? 'Check' : 'Open'}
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
                                        href={
                                            row.waiting
                                                ? checkPage(row.reference)
                                                : show(row.reference)
                                        }
                                        className="block p-4"
                                    >
                                        <span className="block font-semibold">
                                            {row.title}
                                        </span>
                                        <span className="block text-[13px] text-quiet">
                                            {row.reference}, {row.client}
                                        </span>
                                        <span className="mt-3 flex items-end justify-between gap-3">
                                            <span className="text-sm">
                                                {check(row)}
                                            </span>
                                            <Badge {...row.status} />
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
