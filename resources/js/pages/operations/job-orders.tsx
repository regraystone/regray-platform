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
import { jobOrders as jobOrdersPage } from '@/routes/operations';
import { show } from '@/routes/operations/job-orders';
import type { Paging as PagingData } from '@/types/marketing';
import type { JobOrderRow } from '@/types/operations';

type Filters = { tab: string; q: string };

type Props = {
    filters: Filters;
    tabs: { value: string; label: string; count: number }[];
    paging: PagingData;
    job_orders: JobOrderRow[];
};

const link = ({ tab, q }: Filters) =>
    jobOrdersPage({
        query: { ...(tab === 'waiting' ? {} : { tab }), ...(q ? { q } : {}) },
    });

/** The checked orders that need a job order or its update, and those out. */
export default function JobOrders({
    filters,
    tabs,
    paging,
    job_orders,
}: Props) {
    const [search, setSearch] = useState(filters.q);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const isTodo = (row: JobOrderRow) => row.action !== 'Open';
    const checked = (row: JobOrderRow) =>
        row.checked && (
            <span className="block text-[13px] text-quiet">
                Checked by {row.checked.by}, {row.checked.when}
            </span>
        );

    return (
        <>
            <Head title="Job orders" />
            <PageHead title="Job orders">
                An order appears here once the Records Coordinator approves it.
                Create its job order, and update it when a revision changes the
                order.
            </PageHead>

            <nav
                aria-label="Job orders"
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
                id="job-orders"
                className="scroll-mt-20 rounded-md border border-neutral-200"
            >
                {job_orders.length === 0 ? (
                    <EmptyRow>
                        {filters.q
                            ? 'No order matches. Try another search.'
                            : filters.tab === 'waiting'
                              ? 'No orders wait for a job order.'
                              : 'No job orders here yet.'}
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
                                        Order
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[16%]')}
                                    >
                                        Job order
                                    </th>
                                    <th scope="col" className={thClass}>
                                        Status
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[13%]')}
                                    >
                                        <span className="sr-only">Open</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {job_orders.map((row) => (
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
                                            <span className="block font-semibold">
                                                {row.number ?? '—'}
                                            </span>
                                            {row.issued && (
                                                <span className="block text-[13px] text-quiet">
                                                    Submitted {row.issued}
                                                </span>
                                            )}
                                        </td>
                                        <td className="p-3">
                                            <span className="flex flex-wrap gap-1.5">
                                                <Badge {...row.state} />
                                                <Badge {...row.status} />
                                            </span>
                                            {checked(row)}
                                        </td>
                                        <td className="py-3 pr-5 pl-3 text-right">
                                            <Link
                                                href={show(row.reference)}
                                                aria-label={`${row.action} the job order of ${row.reference}`}
                                                className={staffButton({
                                                    variant: isTodo(row)
                                                        ? 'solid'
                                                        : 'outline',
                                                    size: 'tap',
                                                })}
                                            >
                                                {row.action}
                                            </Link>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <ul className="divide-y divide-neutral-200 lg:hidden">
                            {job_orders.map((row) => (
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
                                            {row.number && `, ${row.number}`}
                                        </span>
                                        <span className="mt-3 flex flex-wrap gap-1.5">
                                            <Badge {...row.state} />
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
                <Paging paging={paging} list="job-orders" />
            </div>
        </>
    );
}

JobOrders.layout = {
    breadcrumbs: [{ title: 'Job orders', href: jobOrdersPage() }],
};
