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
import { projects as projectsPage, schedule } from '@/routes/project';
import { show } from '@/routes/project/projects';
import type { Paging as PagingData } from '@/types/marketing';
import type { ProjectRow } from '@/types/project';

type Filters = { tab: string; q: string };

type Props = {
    filters: Filters;
    tabs: { value: string; label: string; count: number }[];
    paging: PagingData;
    projects: ProjectRow[];
};

const link = ({ tab, q }: Filters) =>
    projectsPage({
        query: { ...(tab === 'open' ? {} : { tab }), ...(q ? { q } : {}) },
    });

const href = (row: ProjectRow) =>
    row.action === 'Schedule' ? schedule(row.reference) : show(row.reference);

/** How many of the order's projects are finished, one bar each. */
function Finished({ row }: { row: ProjectRow }) {
    return (
        <span className="flex items-center gap-3">
            <span aria-hidden={true} className="flex gap-1">
                {Array.from({ length: row.projects }, (_, index) => (
                    <span
                        key={index}
                        className={cn(
                            'h-1.5 w-6 rounded-full',
                            index < row.finished
                                ? 'bg-neutral-900'
                                : 'bg-neutral-200',
                        )}
                    />
                ))}
            </span>
            <span className="text-sm whitespace-nowrap">
                {row.finished} of {row.projects}
            </span>
        </span>
    );
}

/** The orders whose materials are all released, from their schedule to the last finished project. */
export default function Projects({ filters, tabs, paging, projects }: Props) {
    const [search, setSearch] = useState(filters.q);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    return (
        <>
            <Head title="Projects" />
            <PageHead title="Projects">
                Everything from the schedule to the last finished project. An
                order appears here once every material is released.
            </PageHead>

            <nav
                aria-label="Projects"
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
                id="projects"
                className="scroll-mt-20 rounded-md border border-neutral-200"
            >
                {projects.length === 0 ? (
                    <EmptyRow>
                        {filters.q
                            ? 'No order matches. Try another search.'
                            : filters.tab === 'open'
                              ? 'No orders are in progress. One appears here once its materials are released.'
                              : 'No completed orders yet.'}
                    </EmptyRow>
                ) : (
                    <>
                        <table className="hidden w-full table-fixed border-collapse lg:table">
                            <thead>
                                <tr className="border-b border-neutral-200">
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[28%] pl-5')}
                                    >
                                        Inquiry
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[15%]')}
                                    >
                                        Status
                                    </th>
                                    <th scope="col" className={thClass}>
                                        Target completion
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[17%]')}
                                    >
                                        Finished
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
                                {projects.map((row) => (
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
                                            <Badge {...row.status} />
                                        </td>
                                        <td className="p-3">
                                            <p className="text-sm font-semibold">
                                                {row.target}
                                            </p>
                                            {row.note && (
                                                <p className="truncate text-[13px] text-quiet">
                                                    {row.note}
                                                </p>
                                            )}
                                        </td>
                                        <td className="p-3">
                                            <Finished row={row} />
                                        </td>
                                        <td className="py-3 pr-5 pl-3 text-right">
                                            <Link
                                                href={href(row)}
                                                aria-label={`${row.action} ${row.reference}`}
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
                            {projects.map((row) => (
                                <li key={row.reference}>
                                    <Link
                                        href={href(row)}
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
                                        <span className="mt-3 block text-sm font-semibold">
                                            {row.target}
                                        </span>
                                        {row.note && (
                                            <span className="block text-[13px] text-quiet">
                                                {row.note}
                                            </span>
                                        )}
                                        <span className="mt-3 block">
                                            <Finished row={row} />
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
            <div className="lg:mt-1 lg:[&>nav]:px-0">
                <Paging paging={paging} list="projects" />
            </div>
        </>
    );
}

Projects.layout = {
    breadcrumbs: [{ title: 'Projects', href: projectsPage() }],
};
