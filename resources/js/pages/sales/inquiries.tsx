import { Head, Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { InquiryMenu, ViewInquiry } from '@/components/staff/inquiry-menu';
import { Paging } from '@/components/staff/paging';
import { Select } from '@/components/staff/select';
import {
    Badge,
    EmptyRow,
    inputClass,
    labelClass,
    PageHead,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { inquiries as inquiriesPage } from '@/routes/sales';
import { show } from '@/routes/sales/inquiries';
import type { Option, Paging as PagingData } from '@/types/marketing';
import type { InquiryListRow } from '@/types/sales';

type Filters = { q: string; status: string | null };

type Props = {
    filters: Filters;
    statuses: Option[];
    payments: Option[];
    paging: PagingData;
    inquiries: InquiryListRow[];
};

export default function Inquiries({
    filters,
    statuses,
    payments,
    paging,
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
                    ...(next.q ? { q: next.q } : {}),
                    ...(next.status ? { status: next.status } : {}),
                },
            }).url,
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <>
            <Head title="Inquiries" />
            <PageHead title="Inquiries">
                <span className="lg:hidden">
                    Every inquiry assigned to you.
                </span>
                <span className="max-lg:hidden">
                    Every inquiry assigned to you and where it stands.
                </span>
            </PageHead>

            <div className="flex flex-col gap-3 lg:-mt-2 lg:mb-4 lg:flex-row lg:items-center lg:justify-between">
                <div className="relative lg:w-[400px]">
                    <Search
                        aria-hidden={true}
                        className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2"
                    />
                    <input
                        type="search"
                        value={search}
                        placeholder="Search inquiries"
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
                <div className="flex items-center gap-2.5 lg:w-[260px]">
                    <label htmlFor="status" className={labelClass}>
                        Status
                    </label>
                    <div className="min-w-0 flex-1">
                        <Select
                            id="status"
                            value={filters.status ?? ''}
                            onChange={(event) =>
                                filter({ status: event.target.value || null })
                            }
                        >
                            <option value="">All open</option>
                            <optgroup label="Inquiry status">
                                <Options options={statuses} />
                            </optgroup>
                            <optgroup label="Payment status">
                                <Options options={payments} />
                            </optgroup>
                        </Select>
                    </div>
                </div>
            </div>

            <div
                id="inquiries"
                className="scroll-mt-20 rounded-md border border-neutral-200"
            >
                {inquiries.length === 0 ? (
                    <EmptyRow>
                        {filters.q || filters.status
                            ? 'No inquiry matches. Try another search or status.'
                            : 'No open inquiries. Marketing assigns them to you.'}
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
                                    {inquiries.map((row) => (
                                        <tr key={row.reference}>
                                            <td className="py-3 pr-3 pl-5 whitespace-nowrap">
                                                {row.date}
                                            </td>
                                            <th
                                                scope="row"
                                                className="p-3 text-left font-bold whitespace-nowrap"
                                            >
                                                <Link
                                                    href={show(row.reference)}
                                                    className="hover:underline"
                                                >
                                                    {row.reference}
                                                </Link>
                                            </th>
                                            <td className="p-3">
                                                <p className="truncate font-semibold">
                                                    {row.client}
                                                </p>
                                                <p className="truncate text-[13px] text-quiet">
                                                    {row.title}
                                                </p>
                                            </td>
                                            <td className="p-3 whitespace-nowrap">
                                                {row.contact ?? <None />}
                                            </td>
                                            <td className="p-3">
                                                <Badges row={row} />
                                            </td>
                                            <td className="p-3">
                                                {row.due ? (
                                                    <Badge
                                                        label={row.due.label}
                                                        tone={row.due.tone}
                                                    />
                                                ) : (
                                                    <None />
                                                )}
                                            </td>
                                            <td className="py-3 pr-5 pl-3">
                                                <div className="flex justify-end">
                                                    <ViewInquiry
                                                        reference={
                                                            row.reference
                                                        }
                                                    />
                                                    <InquiryMenu row={row} />
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <ul className="divide-y divide-neutral-200 lg:hidden">
                            {inquiries.map((row) => (
                                <li
                                    key={row.reference}
                                    className="flex items-start"
                                >
                                    <Link
                                        href={show(row.reference)}
                                        className="block min-w-0 flex-1 py-3.5 pl-4"
                                    >
                                        <span className="block font-semibold">
                                            {row.client}
                                        </span>
                                        <span className="block text-[13px] text-quiet">
                                            {row.reference}, {row.title}
                                        </span>
                                        <Badges
                                            row={row}
                                            due
                                            className="mt-2"
                                        />
                                    </Link>
                                    <div className="pt-1 pr-1">
                                        <InquiryMenu row={row} />
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
            <div className="lg:mt-1 [&>nav]:px-0">
                <Paging paging={paging} list="inquiries" />
            </div>
        </>
    );
}

/** The columns and their widths. Client takes what is left. */
const columns: [string, string][] = [
    ['Date', 'w-[11%]'],
    ['Inquiry no.', 'w-[11%]'],
    ['Client', ''],
    ['Contact', 'w-[13%]'],
    ['Status', 'w-[22%]'],
    ['Due', 'w-[10%]'],
    ['Actions', 'w-[11%]'],
];

function Options({ options }: { options: Option[] }) {
    return options.map((option) => (
        <option key={option.value} value={option.value}>
            {option.label}
        </option>
    ));
}

function Badges({
    row,
    due = false,
    className,
}: {
    row: InquiryListRow;
    /** With how close the target date is. */
    due?: boolean;
    className?: string;
}) {
    return (
        <span className={cn('flex flex-wrap gap-1.5', className)}>
            {row.update.badges.map((badge) => (
                <Badge key={badge.label} {...badge} />
            ))}
            {due && row.due && (
                <Badge label={row.due.label} tone={row.due.tone} />
            )}
        </span>
    );
}

function None() {
    return <span className="text-quiet">—</span>;
}

Inquiries.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiriesPage() }],
};
