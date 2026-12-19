import { Head, Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Select } from '@/components/staff/select';
import { ShowMore } from '@/components/staff/show-more';
import {
    Badge,
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    TabCount,
    tabClass,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { inquiries as inquiriesPage } from '@/routes/sales';
import { show } from '@/routes/sales/inquiries';
import type { Option } from '@/types/marketing';
import type { SalesInquiryRow } from '@/types/sales';

type Tab = 'open' | 'completed' | 'cancelled';

type Filters = { q: string; status: string | null };

type Props = {
    tab: Tab;
    counts: Record<Tab, number>;
    filters: Filters;
    statuses: Option[];
    total: number;
    inquiries: SalesInquiryRow[];
};

const tabs: [Tab, string][] = [
    ['open', 'Open'],
    ['completed', 'Completed'],
    ['cancelled', 'Cancelled'],
];

export default function Inquiries({
    tab,
    counts,
    filters,
    statuses,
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
                },
            }).url,
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const next = (row: SalesInquiryRow) => (
        <span className={cn(row.mine && 'font-semibold')}>
            {row.next}
            {row.mine && (
                <span className="block text-[13px] font-normal text-amber-800">
                    Waiting for you
                </span>
            )}
        </span>
    );

    return (
        <>
            <Head title="Inquiries" />
            <PageHead title="Inquiries">
                The inquiries Marketing assigned to you.
            </PageHead>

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

            <div className="flex flex-col gap-4 lg:my-6 lg:grid lg:grid-cols-[2fr_1fr]">
                <div className="relative lg:self-end">
                    <Search
                        aria-hidden={true}
                        className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2"
                    />
                    <input
                        type="search"
                        value={search}
                        placeholder="Search by client, project or number"
                        aria-label="Search inquiries"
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
                </div>
                {tab === 'open' && (
                    <Field id="status" label="Status">
                        <Select
                            id="status"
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
                )}
            </div>

            <div className="rounded-md border border-neutral-200">
                {inquiries.length === 0 ? (
                    <EmptyRow>
                        {filters.q || filters.status
                            ? 'No inquiry matches. Try another search or status.'
                            : tab === 'open'
                              ? 'No open inquiries. Marketing assigns them to you.'
                              : `No ${tab} inquiries yet.`}
                    </EmptyRow>
                ) : (
                    <>
                        <table className="hidden w-full table-fixed border-collapse lg:table">
                            <thead>
                                <tr className="border-b border-neutral-200">
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[36%] pl-5')}
                                    >
                                        Inquiry
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[21%]')}
                                    >
                                        Status
                                    </th>
                                    <th scope="col" className={thClass}>
                                        What happens next
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[11%]')}
                                    >
                                        Sent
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
                                        <td className="p-3">{next(row)}</td>
                                        <td className="py-3 pr-5 pl-3">
                                            {row.sent}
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
                                        <span className="flex items-start justify-between gap-3">
                                            <span className="min-w-0">
                                                <span className="block font-semibold">
                                                    {row.title}
                                                </span>
                                                <span className="block text-[13px] text-quiet">
                                                    {row.reference},{' '}
                                                    {row.client}
                                                </span>
                                            </span>
                                            <Badge {...row.status} />
                                        </span>
                                        <span className="mt-2 block text-sm">
                                            {next(row)}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
            <div className="lg:mt-1 lg:[&>div]:px-0">
                <ShowMore shown={inquiries.length} total={total} />
            </div>
        </>
    );
}

Inquiries.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiriesPage() }],
};
