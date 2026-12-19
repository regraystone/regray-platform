import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ClaimButton } from '@/components/staff/claim-button';
import { ClosedDays } from '@/components/staff/closed-days';
import {
    ActionBar,
    Badge,
    EmptyRow,
    PageHead,
    StaffButton,
    staffButton,
    tabClass,
    TabCount,
    thClass,
} from '@/components/staff/ui';
import {
    ASSIGN_FORM,
    useAssign,
    VisitPanel,
} from '@/components/staff/visit-panel';
import { cn } from '@/lib/utils';
import { visits as visitsPage } from '@/routes/marketing';
import { create, remind } from '@/routes/marketing/visits';
import type {
    ClosedDay,
    Option,
    SelectedVisit,
    VisitRow,
} from '@/types/marketing';

type Tab = 'action' | 'waiting' | 'confirmed' | 'past';

type Props = {
    needsAction: VisitRow[];
    waiting: VisitRow[];
    confirmed: VisitRow[];
    past: VisitRow[] | null;
    selected: SelectedVisit | null;
    times: Option[];
    today: string;
    closed: ClosedDay[];
};

/** One visit's button, which depends on what it waits for. */
function VisitAction({
    visit,
    tab,
    size,
    className,
}: {
    visit: VisitRow;
    tab: Tab;
    size: 'small' | 'tap';
    className?: string;
}) {
    if (tab === 'past') {
        return null;
    }

    if (visit.unclaimed) {
        return (
            <ClaimButton
                leadId={visit.lead_id}
                name={visit.client}
                size={size}
                className={className}
            />
        );
    }

    const open = (label: string, variant: 'solid' | 'outline') => (
        <Link
            href={visitsPage({ query: { visit: visit.id } })}
            preserveScroll
            className={staffButton({ variant, size, className })}
        >
            {label}
            <span className="sr-only">, {visit.client}</span>
        </Link>
    );

    if (tab === 'action') {
        return open('Assign Sales', 'solid');
    }

    return (
        <>
            {tab === 'waiting' && (
                <StaffButton
                    variant="outline"
                    size={size}
                    className={className}
                    onClick={() =>
                        router.post(
                            remind(visit.id),
                            {},
                            { preserveScroll: true },
                        )
                    }
                >
                    Remind<span className="sr-only"> {visit.sales}</span>
                </StaffButton>
            )}
            {open('Change', 'outline')}
        </>
    );
}

function salesLine(visit: VisitRow, tab: Tab): string | null {
    return tab === 'waiting' && visit.sales && visit.since
        ? `${visit.sales}, ${visit.since}`
        : tab === 'action'
          ? null
          : visit.sales;
}

/** The tables of a wide screen. */
function VisitTable({
    title,
    count,
    aside,
    visits,
    tab,
    empty,
}: {
    title: string;
    count?: number;
    aside?: ReactNode;
    visits: VisitRow[];
    tab: Tab;
    empty: string;
}) {
    return (
        <section className="rounded-md border border-neutral-200">
            <div className="flex min-h-[55px] items-center justify-between gap-3 border-b border-neutral-200 px-5 py-2.5">
                <h2 className="flex items-center gap-1.5 text-base font-semibold">
                    {title}
                    {!!count && <Badge label={String(count)} tone="amber" />}
                </h2>
                {aside}
            </div>
            {visits.length === 0 ? (
                <EmptyRow>{empty}</EmptyRow>
            ) : (
                <table className="w-full table-fixed border-collapse">
                    <thead>
                        <tr className="border-b border-neutral-200">
                            <th
                                scope="col"
                                className={cn(thClass, 'w-[32%] pl-5')}
                            >
                                Client
                            </th>
                            <th scope="col" className={cn(thClass, 'w-[21%]')}>
                                Visit
                            </th>
                            <th scope="col" className={thClass}>
                                Status
                            </th>
                            <th
                                scope="col"
                                className={cn(
                                    thClass,
                                    tab === 'waiting' ? 'w-[26%]' : 'w-[22%]',
                                )}
                            >
                                <span className="sr-only">Action</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-neutral-200">
                        {visits.map((visit) => (
                            <tr key={visit.id}>
                                <td className="py-3 pr-3 pl-5">
                                    <p className="truncate font-semibold">
                                        {visit.client}
                                    </p>
                                    <p className="text-[13px]/[1.4] text-quiet">
                                        {visit.about}
                                    </p>
                                </td>
                                <td className="p-3">
                                    <p className="font-semibold">{visit.day}</p>
                                    <p className="text-[13px]/[1.4] text-quiet">
                                        {visit.time}
                                        {visit.soon && `, ${visit.soon}`}
                                    </p>
                                </td>
                                <td className="p-3">
                                    <Badge {...visit.status} />
                                    {salesLine(visit, tab) && (
                                        <p className="mt-0.5 text-[13px]/[1.4] text-quiet">
                                            {salesLine(visit, tab)}
                                        </p>
                                    )}
                                </td>
                                <td className="py-3 pr-5 pl-3">
                                    <div className="flex justify-end gap-2">
                                        <VisitAction
                                            visit={visit}
                                            tab={tab}
                                            size="small"
                                        />
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </section>
    );
}

/** One visit on a phone. */
function VisitCard({ visit, tab }: { visit: VisitRow; tab: Tab }) {
    return (
        <li className="flex flex-col gap-2.5 rounded-md border border-neutral-200 p-4">
            <div className="flex items-center justify-between gap-3">
                <div className="min-w-0">
                    <p className="font-semibold">{visit.client}</p>
                    <p className="text-[13px] text-quiet">{visit.about}</p>
                </div>
                <Badge {...visit.status} />
            </div>
            <div>
                <p className="font-semibold">
                    {visit.day} at {visit.time}
                    {visit.soon && `, ${visit.soon}`}
                </p>
                {salesLine(visit, tab) && (
                    <p className="text-[13px] text-quiet">
                        {salesLine(visit, tab)}
                    </p>
                )}
            </div>
            <div className="flex gap-2 empty:hidden">
                <VisitAction
                    visit={visit}
                    tab={tab}
                    size="tap"
                    className="flex-1"
                />
            </div>
        </li>
    );
}

export default function Visits({
    needsAction,
    waiting,
    confirmed,
    past,
    selected,
    times,
    today,
    closed,
}: Props) {
    const lists: Record<Tab, VisitRow[]> = {
        action: needsAction,
        waiting,
        confirmed,
        past: past ?? [],
    };
    const titles: Record<Tab, string> = {
        action: 'Needs action',
        waiting: 'Waiting for Sales',
        confirmed: 'Confirmed',
        past: 'Past visits',
    };
    const empty: Record<Tab, string> = {
        action: 'Nothing to do. New visits show up here.',
        waiting: 'No visit is waiting for Sales.',
        confirmed: 'No confirmed visits yet.',
        past: 'No past visits yet.',
    };
    const selectedTab: Tab =
        (['action', 'waiting', 'confirmed'] as const).find((key) =>
            lists[key].some((visit) => visit.id === selected?.id),
        ) ?? 'action';
    const [tab, setTab] = useState<Tab>(past ? 'past' : selectedTab);
    const assigning = useAssign(selected);
    const onPhone = selected !== null && tab === selectedTab;
    const cards = lists[tab].filter(
        (visit) => !onPhone || visit.id !== selected.id,
    );

    return (
        <>
            <Head title="Showroom visits" />
            <PageHead
                title="Showroom visits"
                action={
                    <Link href={create()} className={staffButton()}>
                        <Plus aria-hidden={true} className="size-4" />
                        Book for a client
                    </Link>
                }
            >
                <span className="max-lg:sr-only">
                    Claim the client’s lead, then choose the sales person. They
                    approve the visit.
                </span>
            </PageHead>

            <nav
                aria-label="Visits by stage"
                className="-mx-4 flex gap-2 overflow-x-auto px-4 lg:hidden"
            >
                {(['action', 'waiting', 'confirmed'] as const).map((key) => (
                    <button
                        key={key}
                        type="button"
                        aria-pressed={tab === key}
                        onClick={() => setTab(key)}
                        className={tabClass(tab === key)}
                    >
                        {titles[key]}
                        <TabCount count={lists[key].length} />
                    </button>
                ))}
                {past ? (
                    <button
                        type="button"
                        aria-pressed={tab === 'past'}
                        onClick={() => setTab('past')}
                        className={tabClass(tab === 'past')}
                    >
                        Past
                    </button>
                ) : (
                    <Link
                        href={visitsPage({ query: { past: 1 } })}
                        className={tabClass(false)}
                    >
                        Past
                    </Link>
                )}
            </nav>

            <div className="flex flex-col gap-6 lg:flex-row lg:items-start">
                <div className="hidden min-w-0 flex-1 flex-col gap-6 lg:flex">
                    <VisitTable
                        title={titles.action}
                        count={needsAction.length}
                        visits={needsAction}
                        tab="action"
                        empty={empty.action}
                    />
                    <VisitTable
                        title={titles.waiting}
                        visits={waiting}
                        tab="waiting"
                        empty={empty.waiting}
                    />
                    <VisitTable
                        title={titles.confirmed}
                        visits={confirmed}
                        tab="confirmed"
                        empty={empty.confirmed}
                        aside={
                            <Link
                                href={visitsPage({
                                    query: past ? {} : { past: 1 },
                                })}
                                preserveScroll
                                className="inline-flex min-h-9 items-center rounded-md px-3 text-xs font-bold tracking-[0.08em] uppercase hover:bg-neutral-100"
                            >
                                {past ? 'Hide past visits' : 'Past visits'}
                            </Link>
                        }
                    />
                    {past && (
                        <VisitTable
                            title={titles.past}
                            visits={past}
                            tab="past"
                            empty={empty.past}
                        />
                    )}
                </div>

                <ul className="flex flex-col gap-4 empty:hidden lg:hidden">
                    {cards.map((visit) => (
                        <VisitCard key={visit.id} visit={visit} tab={tab} />
                    ))}
                </ul>
                {lists[tab].length === 0 && (
                    <p className="text-quiet lg:hidden">{empty[tab]}</p>
                )}

                <div className="flex flex-col gap-6 lg:w-[360px] lg:shrink-0">
                    {selected && (
                        <VisitPanel
                            visit={selected}
                            assigning={assigning}
                            times={times}
                            today={today}
                            className={cn(!onPhone && 'max-lg:hidden')}
                        />
                    )}
                    <ClosedDays
                        title="Closed this month"
                        days={closed}
                        className="max-lg:hidden"
                    />
                </div>
            </div>

            <ActionBar>
                <div className="flex gap-2">
                    {onPhone && (
                        <StaffButton
                            type="submit"
                            form={ASSIGN_FORM}
                            size="bar"
                            disabled={!assigning.ready}
                            className="flex-1"
                        >
                            {assigning.label}
                        </StaffButton>
                    )}
                    <Link
                        href={create()}
                        className={cn(
                            staffButton({
                                size: 'bar',
                                variant: onPhone ? 'outline' : 'solid',
                            }),
                            onPhone && 'w-12 px-0',
                        )}
                    >
                        <Plus aria-hidden={true} className="size-4" />
                        <span className={cn(onPhone && 'sr-only')}>
                            Book for a client
                        </span>
                    </Link>
                </div>
            </ActionBar>
        </>
    );
}

Visits.layout = {
    breadcrumbs: [{ title: 'Showroom visits', href: visitsPage() }],
};
