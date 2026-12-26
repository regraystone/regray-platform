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
import { releases as releasesPage } from '@/routes/supply';
import type { Paging as PagingData } from '@/types/marketing';
import type { ReleaseRow } from '@/types/supply';

type Filters = { tab: string; q: string };

type Props = {
    filters: Filters;
    tabs: { value: string; label: string; count: number }[];
    paging: PagingData;
    releases: ReleaseRow[];
};

const link = ({ tab, q }: Filters) =>
    releasesPage({
        query: { ...(tab === 'todo' ? {} : { tab }), ...(q ? { q } : {}) },
    });

const empty: Record<string, string> = {
    todo: 'No orders wait for their materials.',
    supplies: 'The installers have not asked for more supplies.',
    returns: 'No returns to check.',
    all: 'No orders here yet.',
};

/** The orders whose materials Supply Operations releases, and the returns of cancelled ones. */
export default function Releases({ filters, tabs, paging, releases }: Props) {
    const [search, setSearch] = useState(filters.q);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    return (
        <>
            <Head title="Material release" />
            <PageHead title="Material release">
                An order appears here once its materials list is in, or its job
                order is out with nothing to install. Release its stone and
                supplies to each project. You can release part of it.
            </PageHead>

            <nav
                aria-label="Material release"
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
                id="releases"
                className="scroll-mt-20 rounded-md border border-neutral-200"
            >
                {releases.length === 0 ? (
                    <EmptyRow>
                        {filters.q
                            ? 'No order matches. Try another search.'
                            : (empty[filters.tab] ?? empty.all)}
                    </EmptyRow>
                ) : (
                    <>
                        <table className="hidden w-full table-fixed border-collapse lg:table">
                            <thead>
                                <tr className="border-b border-neutral-200">
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'pl-5')}
                                    >
                                        Order
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[16%]')}
                                    >
                                        Target date
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[30%]')}
                                    >
                                        Materials
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[16%]')}
                                    >
                                        <span className="sr-only">Open</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {releases.map((row) => (
                                    <tr key={row.reference}>
                                        <td className="py-3 pr-3 pl-5">
                                            <p className="truncate font-semibold">
                                                {row.title}
                                            </p>
                                            <p className="truncate text-[13px] text-quiet">
                                                {row.reference}, {row.client}
                                                {row.job_order &&
                                                    `, ${row.job_order}`}
                                            </p>
                                        </td>
                                        <td className="p-3 text-sm">
                                            {row.target_date ?? '—'}
                                        </td>
                                        <td className="p-3">
                                            <span className="flex flex-wrap gap-1.5">
                                                <Badge {...row.state} />
                                                <Badge {...row.status} />
                                            </span>
                                        </td>
                                        <td className="py-3 pr-5 pl-3 text-right">
                                            <Link
                                                href={row.url}
                                                aria-label={`${row.action}, ${row.reference}`}
                                                className={staffButton({
                                                    variant:
                                                        row.action === 'Open'
                                                            ? 'outline'
                                                            : 'solid',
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
                            {releases.map((row) => (
                                <li key={row.reference}>
                                    <Link href={row.url} className="block p-4">
                                        <span className="block font-semibold">
                                            {row.title}
                                        </span>
                                        <span className="block text-[13px] text-quiet">
                                            {row.reference}, {row.client}
                                            {row.target_date &&
                                                `, target ${row.target_date}`}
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
                <Paging paging={paging} list="releases" />
            </div>
        </>
    );
}

Releases.layout = {
    breadcrumbs: [{ title: 'Material release', href: releasesPage() }],
};
