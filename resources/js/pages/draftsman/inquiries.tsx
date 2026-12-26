import { Head, Link, router } from '@inertiajs/react';
import { FileText, MapPin, MessageCircleMore, Search } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { VisitDetails } from '@/components/staff/draftsman-visit';
import { Paging } from '@/components/staff/paging';
import {
    Badge,
    EmptyRow,
    inputClass,
    PageHead,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { inquiries as inquiriesPage } from '@/routes/draftsman';
import type {
    DraftsmanRow,
    DraftsmanStats,
    DraftsmanVisit,
} from '@/types/draftsman';
import type { Paging as PagingData } from '@/types/marketing';

type Props = {
    filters: { q: string };
    stats: DraftsmanStats;
    paging: PagingData;
    inquiries: DraftsmanRow[];
    next_visit: DraftsmanVisit | null;
};

/** "Paolo Santiago and Kim Abad", or with commas for more. */
const names = (list: string[]): string =>
    list.length < 3
        ? list.join(' and ')
        : `${list.slice(0, -1).join(', ')} and ${list.at(-1)}`;

function Stat({
    label,
    value,
    note,
    icon: Icon,
}: {
    label: string;
    value: number;
    note: string;
    icon: LucideIcon;
}) {
    return (
        <div className="flex h-full flex-col gap-1 rounded-md border border-neutral-200 p-4 lg:p-5">
            <span className="flex items-center justify-between text-xs font-semibold tracking-wide uppercase">
                {label}
                <Icon aria-hidden={true} className="size-4 text-quiet" />
            </span>
            <span className="text-2xl font-bold tracking-[-0.03em]">
                {value}
            </span>
            <span className="text-[13px] text-quiet">{note}</span>
        </div>
    );
}

function Step({ row }: { row: DraftsmanRow }) {
    return (
        <span
            className={cn(
                'text-sm',
                row.next.mine ? 'font-semibold' : 'text-quiet',
            )}
        >
            {row.next.text}
        </span>
    );
}

/** The inquiries the draftsman is assigned to, what they do next on each, and the next site visit. */
export default function DraftsmanInquiries({
    filters,
    stats,
    paging,
    inquiries,
    next_visit,
}: Props) {
    const [search, setSearch] = useState(filters.q);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    return (
        <>
            <Head title="My inquiries" />
            <PageHead title="My inquiries" plain>
                The inquiries you are assigned to. Answer drawing, measurement
                and technical questions in each group chat, and take the
                measurements at the site visit with Sales.
            </PageHead>

            <div className="mt-4 grid gap-3 sm:grid-cols-3 lg:mt-0 lg:gap-4">
                <Stat
                    label="Assigned"
                    value={stats.assigned}
                    icon={FileText}
                    note={
                        stats.sales.length > 0
                            ? `With ${names(stats.sales)}`
                            : 'None open right now'
                    }
                />
                <Stat
                    label="Site visits"
                    value={stats.visits}
                    icon={MapPin}
                    note={stats.next_visit ?? 'None booked'}
                />
                <Stat
                    label="Questions"
                    value={stats.questions}
                    icon={MessageCircleMore}
                    note={
                        stats.questions > 0
                            ? 'Waiting in group chats'
                            : 'None waiting'
                    }
                />
            </div>

            <div className="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start">
                <section
                    aria-labelledby="assigned"
                    className="min-w-0 rounded-md border border-neutral-200"
                >
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-neutral-200 px-4 py-3 lg:px-5">
                        <h2 id="assigned" className="font-semibold">
                            Assigned to you
                        </h2>
                        <div className="w-full sm:w-72">
                            <span className="relative block">
                                <Search
                                    aria-hidden={true}
                                    className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2"
                                />
                                <input
                                    id="search"
                                    type="search"
                                    aria-label="Search your inquiries"
                                    value={search}
                                    placeholder="Client, project or number"
                                    onChange={(event) => {
                                        const q = event.target.value;
                                        setSearch(q);
                                        clearTimeout(timer.current);
                                        timer.current = setTimeout(
                                            () =>
                                                router.get(
                                                    inquiriesPage({
                                                        query: q ? { q } : {},
                                                    }).url,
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
                        </div>
                    </div>

                    <div id="inquiries" className="scroll-mt-20">
                        {inquiries.length === 0 ? (
                            <EmptyRow>
                                {filters.q
                                    ? 'No inquiry matches. Try another search.'
                                    : 'No open inquiries. Marketing assigns you when they qualify one.'}
                            </EmptyRow>
                        ) : (
                            <>
                                <table className="hidden w-full table-fixed border-collapse lg:table">
                                    <thead>
                                        <tr className="border-b border-neutral-200">
                                            <th
                                                scope="col"
                                                className={cn(
                                                    thClass,
                                                    'w-[28%] pl-5',
                                                )}
                                            >
                                                Inquiry
                                            </th>
                                            <th scope="col" className={thClass}>
                                                Where it is
                                            </th>
                                            <th
                                                scope="col"
                                                className={cn(
                                                    thClass,
                                                    'w-[22%]',
                                                )}
                                            >
                                                Status
                                            </th>
                                            <th
                                                scope="col"
                                                className={cn(
                                                    thClass,
                                                    'w-[22%]',
                                                )}
                                            >
                                                Your next step
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-neutral-200">
                                        {inquiries.map((row) => (
                                            <tr
                                                key={row.reference}
                                                className="relative hover:bg-neutral-50"
                                            >
                                                <td className="py-3 pr-3 pl-5">
                                                    <Link
                                                        href={row.url}
                                                        className="block truncate font-semibold after:absolute after:inset-0"
                                                    >
                                                        {row.reference},{' '}
                                                        {row.client}
                                                    </Link>
                                                    <p className="truncate text-[13px] text-quiet">
                                                        {row.title}
                                                    </p>
                                                </td>
                                                <td className="p-3 text-sm">
                                                    {row.where}
                                                </td>
                                                <td className="p-3">
                                                    <Badge {...row.status} />
                                                </td>
                                                <td className="p-3">
                                                    <Step row={row} />
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>

                                <ul className="divide-y divide-neutral-200 lg:hidden">
                                    {inquiries.map((row) => (
                                        <li key={row.reference}>
                                            <Link
                                                href={row.url}
                                                className="flex flex-col gap-1.5 px-4 py-3.5"
                                            >
                                                <span className="flex items-start justify-between gap-3">
                                                    <span className="min-w-0">
                                                        <span className="block font-semibold">
                                                            {row.reference},{' '}
                                                            {row.client}
                                                        </span>
                                                        <span className="block text-[13px] text-quiet">
                                                            {row.title}
                                                        </span>
                                                    </span>
                                                    <Badge {...row.status} />
                                                </span>
                                                <span className="text-sm">
                                                    {row.where}
                                                </span>
                                                <Step row={row} />
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}
                    </div>
                    <Paging paging={paging} list="inquiries" />
                </section>

                <section
                    aria-labelledby="next-visit"
                    className="flex flex-col gap-4 rounded-md border border-neutral-900 p-5 ring-1 ring-neutral-900"
                >
                    <h2
                        id="next-visit"
                        className="text-xl font-semibold tracking-[-0.02em]"
                    >
                        Next site visit
                    </h2>
                    {next_visit ? (
                        <VisitDetails visit={next_visit} />
                    ) : (
                        <p className="text-sm text-quiet">
                            None booked. Sales books the site visit, and you are
                            told the date.
                        </p>
                    )}
                </section>
            </div>
        </>
    );
}

DraftsmanInquiries.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiriesPage() }],
};
