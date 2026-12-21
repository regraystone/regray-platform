import { Head, Link, router } from '@inertiajs/react';
import { ChevronDown, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Select } from '@/components/staff/select';
import { ShowMore } from '@/components/staff/show-more';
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
import { inquiries as inquiriesPage } from '@/routes/owner';
import { show as review } from '@/routes/owner/approvals';
import { show } from '@/routes/owner/inquiries';
import type { Option } from '@/types/marketing';
import type { OwnerInquiryRow } from '@/types/owner';

type Filters = {
    tab: string;
    q: string;
    step: string | null;
    status: string | null;
    sales: string | null;
    sort: string;
};

type Counted = Option & { count: number };

type Props = {
    filters: Filters;
    tabs: Counted[];
    steps: Counted[];
    statuses: Option[];
    sales_people: Option[];
    sorts: Option[];
    total: number;
    inquiries: OwnerInquiryRow[];
};

export default function Inquiries({
    filters,
    tabs,
    steps,
    statuses,
    sales_people,
    sorts,
    total,
    inquiries,
}: Props) {
    const [search, setSearch] = useState(filters.q);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    const isOpen = filters.tab === 'open';

    useEffect(() => () => clearTimeout(timer.current), []);

    const filter = (changes: Partial<Filters>) => {
        const next = { ...filters, q: search, ...changes };

        router.get(
            inquiriesPage({
                query: {
                    ...(next.tab !== 'open' ? { tab: next.tab } : {}),
                    ...(next.q ? { q: next.q } : {}),
                    ...(next.step ? { step: next.step } : {}),
                    ...(next.status ? { status: next.status } : {}),
                    ...(next.sales ? { sales: next.sales } : {}),
                    ...(next.sort !== 'needs' ? { sort: next.sort } : {}),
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

    const stepButtons = (className: string) =>
        steps.map((step) => (
            <button
                key={step.value}
                type="button"
                aria-pressed={filters.step === step.value}
                onClick={() =>
                    filter({
                        tab: 'open',
                        step: filters.step === step.value ? null : step.value,
                        // One status is in one step only.
                        status: null,
                    })
                }
                className={cn(
                    'cursor-pointer text-left outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-inset',
                    filters.step === step.value
                        ? 'bg-neutral-900 text-neutral-50'
                        : 'hover:bg-neutral-50',
                    className,
                )}
            >
                <span className="font-display font-semibold lg:block lg:text-2xl">
                    {step.count}
                </span>
                <span className="text-sm lg:mt-1 lg:block lg:text-[13px]">
                    {step.label}
                </span>
            </button>
        ));

    return (
        <>
            <Head title="Inquiries" />
            <PageHead title="Inquiries">
                Every inquiry at Regray. The ones that need you come first.
            </PageHead>

            <div className="relative order-1 lg:hidden">
                <SearchField value={search} onSearch={find} />
            </div>

            <section
                aria-label="Open inquiries by step"
                className="hidden divide-x divide-neutral-200 overflow-hidden rounded-md border border-neutral-200 lg:grid lg:grid-cols-5"
            >
                {stepButtons('p-4')}
            </section>

            <div
                role="group"
                aria-label="Which inquiries"
                className="order-2 -mx-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:mt-7 lg:gap-1 lg:border-b lg:border-neutral-200 lg:px-0"
            >
                {tabs.map((tab) => (
                    <button
                        key={tab.value}
                        type="button"
                        aria-pressed={filters.tab === tab.value}
                        onClick={() =>
                            filter({
                                tab: tab.value,
                                step: null,
                                status: null,
                            })
                        }
                        className={cn(
                            'cursor-pointer',
                            tabClass(filters.tab === tab.value),
                        )}
                    >
                        {tab.label}
                        <TabCount count={tab.count} />
                    </button>
                ))}
            </div>

            <details
                className="group order-3 rounded-md border border-neutral-200 lg:hidden"
                open={filters.step !== null}
            >
                <summary className="flex min-h-16 cursor-pointer list-none items-center justify-between gap-3 px-4 [&::-webkit-details-marker]:hidden">
                    <span>
                        <span className="block font-semibold">
                            Open inquiries by step
                        </span>
                        <span className="block text-[13px] text-quiet">
                            Tap a step to see only those
                        </span>
                    </span>
                    <ChevronDown
                        aria-hidden={true}
                        className="size-5 shrink-0 transition-transform group-open:rotate-180"
                    />
                </summary>
                <div className="flex flex-col divide-y divide-neutral-200 border-t border-neutral-200">
                    {stepButtons(
                        'flex min-h-11 flex-row-reverse items-center justify-between px-4 py-2',
                    )}
                </div>
            </details>

            <div
                className={cn(
                    'order-4 grid gap-4 lg:my-6',
                    isOpen
                        ? 'grid-cols-2 lg:grid-cols-[1.65fr_1fr_1fr_1fr]'
                        : 'grid-cols-2 lg:grid-cols-[1.65fr_1fr_1fr]',
                )}
            >
                <div className="relative hidden lg:block lg:self-end">
                    <SearchField value={search} onSearch={find} />
                </div>
                {isOpen && (
                    <Field id="status" label="Status">
                        <Select
                            id="status"
                            value={filters.status ?? ''}
                            onChange={(event) =>
                                filter({
                                    status: event.target.value || null,
                                    step: null,
                                })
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
                <Field id="sales" label="Sales person">
                    <Select
                        id="sales"
                        value={filters.sales ?? ''}
                        onChange={(event) =>
                            filter({ sales: event.target.value || null })
                        }
                    >
                        <option value="">Everyone</option>
                        {sales_people.map((person) => (
                            <option key={person.value} value={person.value}>
                                {person.label}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field
                    id="sort"
                    label="Sort by"
                    className={cn(isOpen && 'max-lg:col-span-2')}
                >
                    <Select
                        id="sort"
                        value={filters.sort}
                        onChange={(event) =>
                            filter({ sort: event.target.value })
                        }
                    >
                        {sorts.map((sort) => (
                            <option key={sort.value} value={sort.value}>
                                {sort.label}
                            </option>
                        ))}
                    </Select>
                </Field>
            </div>

            <div className="order-5 rounded-md border border-neutral-200">
                {inquiries.length === 0 ? (
                    <EmptyRow>
                        No inquiry matches. Try another search or filter.
                    </EmptyRow>
                ) : (
                    <Rows rows={inquiries} />
                )}
            </div>
            <div className="order-6 lg:mt-1 lg:[&>div]:px-0">
                <ShowMore shown={inquiries.length} total={total} />
            </div>
        </>
    );
}

/** The search box. A phone shows it above the tabs, and a wide screen beside the filters. */
function SearchField({
    value,
    onSearch,
}: {
    value: string;
    onSearch: (q: string) => void;
}) {
    return (
        <>
            <Search
                aria-hidden={true}
                className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2"
            />
            <input
                type="search"
                value={value}
                placeholder="Search by client, project or number"
                aria-label="Search inquiries"
                onChange={(event) => onSearch(event.target.value)}
                className={cn(inputClass, 'pl-10')}
            />
        </>
    );
}

function Rows({ rows }: { rows: OwnerInquiryRow[] }) {
    const open = (row: OwnerInquiryRow) => (
        <Link
            href={row.review ? review(row.review.id) : show(row.reference)}
            aria-label={`${row.review ? 'Review' : 'Open'} ${row.reference}`}
            className={staffButton({
                variant: row.review ? 'solid' : 'outline',
                size: 'tap',
            })}
        >
            {row.review ? 'Review' : 'Open'}
        </Link>
    );

    return (
        <>
            <table className="hidden w-full table-fixed border-collapse lg:table">
                <thead>
                    <tr className="border-b border-neutral-200">
                        <th scope="col" className={cn(thClass, 'w-[31%] pl-5')}>
                            Inquiry
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[23%]')}>
                            Status
                        </th>
                        <th scope="col" className={thClass}>
                            Sales
                        </th>
                        <th
                            scope="col"
                            className={cn(thClass, 'w-[15%] text-right')}
                        >
                            Total
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[13%] pr-5')}>
                            <span className="sr-only">Open</span>
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-neutral-200">
                    {rows.map((row) => (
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
                                {row.why && (
                                    <p
                                        title={row.why}
                                        className="mt-1 truncate text-[13px] text-quiet"
                                    >
                                        {row.why}
                                    </p>
                                )}
                            </td>
                            <td
                                className={cn(
                                    'p-3',
                                    !row.sales && 'text-[13px] text-quiet',
                                )}
                            >
                                {row.sales ?? 'Not assigned yet'}
                            </td>
                            <td
                                className={cn(
                                    'p-3 text-right',
                                    !row.total && 'text-[13px] text-quiet',
                                )}
                            >
                                {row.total ?? 'Not quoted yet'}
                            </td>
                            <td className="py-3 pr-5 pl-3 text-right">
                                {open(row)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <ul className="divide-y divide-neutral-200 lg:hidden">
                {rows.map((row) => (
                    <li key={row.reference} className="p-4">
                        <div className="flex items-start justify-between gap-3">
                            <div className="min-w-0">
                                <p className="font-semibold">{row.title}</p>
                                <p className="text-[13px] text-quiet">
                                    {row.reference}, {row.client}
                                </p>
                            </div>
                            <Badge {...row.status} />
                        </div>
                        {row.why && (
                            <p className="mt-2 text-sm text-quiet">{row.why}</p>
                        )}
                        <div className="mt-2 flex items-end justify-between gap-3">
                            <div className="min-w-0">
                                {row.total && (
                                    <p className="font-semibold">{row.total}</p>
                                )}
                                <p className="text-[13px] text-quiet">
                                    {[
                                        !row.total && 'Not quoted yet',
                                        row.sales ?? 'Not assigned yet',
                                    ]
                                        .filter(Boolean)
                                        .join('. ')}
                                </p>
                            </div>
                            {open(row)}
                        </div>
                    </li>
                ))}
            </ul>
        </>
    );
}

Inquiries.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiriesPage() }],
};
