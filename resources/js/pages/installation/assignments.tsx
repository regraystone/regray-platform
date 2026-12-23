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
import { assignments as assignmentsPage } from '@/routes/installation';
import { show } from '@/routes/installation/assignments';
import type { Paging as PagingData } from '@/types/marketing';
import type { AssignmentRow } from '@/types/installation';

type Filters = { tab: string; q: string };

type Props = {
    filters: Filters;
    tabs: { value: string; label: string; count: number }[];
    paging: PagingData;
    assignments: AssignmentRow[];
};

const link = ({ tab, q }: Filters) =>
    assignmentsPage({
        query: { ...(tab === 'waiting' ? {} : { tab }), ...(q ? { q } : {}) },
    });

/** The orders whose job order is out, waiting for their installers and materials list. */
export default function Assignments({
    filters,
    tabs,
    paging,
    assignments,
}: Props) {
    const [search, setSearch] = useState(filters.q);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const installers = (row: AssignmentRow) =>
        row.projects.map((project) => (
            <span key={project.name} className="block truncate text-[13px]">
                <span className="font-semibold">{project.name}:</span>{' '}
                <span className="text-quiet">
                    {project.installers ?? 'No installers yet'}
                </span>
            </span>
        ));

    return (
        <>
            <Head title="Assignments" />
            <PageHead title="Assignments">
                An order appears here once its job order is out and it is
                installed on site. Pick the installers for each project, then
                type in the materials list they give.
            </PageHead>

            <nav
                aria-label="Assignments"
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
                id="assignments"
                className="scroll-mt-20 rounded-md border border-neutral-200"
            >
                {assignments.length === 0 ? (
                    <EmptyRow>
                        {filters.q
                            ? 'No order matches. Try another search.'
                            : filters.tab === 'waiting'
                              ? 'No orders wait for installers.'
                              : 'No orders here yet.'}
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
                                        Order
                                    </th>
                                    <th scope="col" className={thClass}>
                                        Installers
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[14%]')}
                                    >
                                        Target date
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[20%]')}
                                    >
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
                                {assignments.map((row) => (
                                    <tr key={row.reference}>
                                        <td className="py-3 pr-3 pl-5">
                                            <p className="truncate font-semibold">
                                                {row.title}
                                            </p>
                                            <p className="truncate text-[13px] text-quiet">
                                                {row.reference}, {row.client}
                                            </p>
                                            {row.job_order && (
                                                <p className="truncate text-[13px] text-quiet">
                                                    Job order {row.job_order}
                                                    {row.issued &&
                                                        `, ${row.issued}`}
                                                </p>
                                            )}
                                        </td>
                                        <td className="p-3">
                                            {installers(row)}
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
                                                href={show(row.reference)}
                                                aria-label={`${row.action} the installers of ${row.reference}`}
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
                            {assignments.map((row) => (
                                <li key={row.reference}>
                                    <Link
                                        href={show(row.reference)}
                                        className="block p-4"
                                    >
                                        <span className="block font-semibold">
                                            {row.title}
                                        </span>
                                        <span className="mb-2 block text-[13px] text-quiet">
                                            {row.reference}, {row.client}
                                            {row.target_date &&
                                                `, target ${row.target_date}`}
                                        </span>
                                        {installers(row)}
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
                <Paging paging={paging} list="assignments" />
            </div>
        </>
    );
}

Assignments.layout = {
    breadcrumbs: [{ title: 'Assignments', href: assignmentsPage() }],
};
