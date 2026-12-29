import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { AssignVisit, BookVisitWindow } from '@/components/admin/visit-windows';
import type { Booking } from '@/components/admin/visit-windows';
import { ClaimButton } from '@/components/staff/claim-button';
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
import { VisitActions } from '@/components/staff/visit-actions';
import { VisitDialog } from '@/components/staff/visit-panel';
import { cn } from '@/lib/utils';
import { visits as visitsPage } from '@/routes/marketing';
import { create } from '@/routes/marketing/visits';
import type {
    ListedVisit,
    Option,
    SelectedVisit,
    VisitRow,
} from '@/types/marketing';

type StageTab = 'waiting' | 'confirmed' | 'past';

type Props = {
    needsAction: VisitRow[];
    waiting: ListedVisit[];
    confirmed: ListedVisit[];
    past: ListedVisit[] | null;
    selected: SelectedVisit | null;
    /** For the Administrator, who books in a window. */
    booking: Booking | null;
    times: Option[];
    today: string;
};

/** Claim the client's lead, or pick who takes the visit. */
function ActionButton({ visit }: { visit: VisitRow }) {
    return visit.unclaimed ? (
        <ClaimButton
            leadId={visit.lead_id}
            name={visit.client}
            size="tap"
            className="w-full"
        />
    ) : (
        <Link
            href={visitsPage({ query: { visit: visit.id } })}
            preserveScroll
            className={staffButton({ size: 'tap', className: 'w-full' })}
        >
            Assign Sales
            <span className="sr-only">, {visit.client}</span>
        </Link>
    );
}

/** The tables of a wide screen. */
function VisitTable({
    title,
    aside,
    visits,
    stage,
    empty,
    times,
    today,
}: {
    title: string;
    aside?: ReactNode;
    visits: ListedVisit[];
    stage: StageTab;
    empty: string;
    times: Option[];
    today: string;
}) {
    return (
        <section className="rounded-md border border-neutral-200">
            <div className="flex min-h-[55px] items-center justify-between gap-3 border-b border-neutral-200 px-5 py-2.5">
                <h2 className="text-base font-semibold">{title}</h2>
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
                                className={cn(thClass, 'w-[28%] pl-5')}
                            >
                                Client
                            </th>
                            <th scope="col" className={cn(thClass, 'w-[20%]')}>
                                Visit
                            </th>
                            <th scope="col" className={cn(thClass, 'w-[20%]')}>
                                Status
                            </th>
                            <th scope="col" className={thClass}>
                                Sales person
                            </th>
                            <th
                                scope="col"
                                className={cn(
                                    thClass,
                                    'w-[13%] pr-5 text-right',
                                )}
                            >
                                Actions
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
                                </td>
                                <td className="p-3">
                                    <p className="font-semibold">
                                        {visit.sales ?? (
                                            <span className="font-normal text-quiet">
                                                None
                                            </span>
                                        )}
                                    </p>
                                    {stage === 'waiting' && visit.since && (
                                        <p className="text-[13px]/[1.4] text-quiet">
                                            {visit.since}
                                        </p>
                                    )}
                                </td>
                                <td className="py-3 pr-5 pl-3">
                                    <div className="flex justify-end">
                                        <VisitActions
                                            visit={visit}
                                            stage={stage}
                                            times={times}
                                            today={today}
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

/** A visit that needs action, highlighted as a card like an unclaimed lead. */
function ActionCard({ visit }: { visit: VisitRow }) {
    const note = [
        visit.soon && `${visit.soon[0].toUpperCase()}${visit.soon.slice(1)}.`,
        visit.hint,
    ]
        .filter(Boolean)
        .join(' ');

    return (
        <li className="flex flex-col gap-2.5 rounded-md border border-neutral-200 p-4 lg:gap-3 lg:px-5 lg:py-[18px]">
            <div className="flex items-start justify-between gap-2">
                <div className="min-w-0">
                    <h3 className="font-sans font-semibold">{visit.client}</h3>
                    <p className="text-[13px] text-quiet">{visit.about}</p>
                </div>
                <Badge {...visit.status} />
            </div>
            <div className="flex-1">
                <p className="font-semibold">
                    {visit.day} at {visit.time}
                </p>
                {note && <p className="text-[13px] text-quiet">{note}</p>}
            </div>
            <ActionButton visit={visit} />
        </li>
    );
}

/** One visit on a phone. Tapping it opens the view. */
function VisitCard({
    visit,
    stage,
    times,
    today,
}: {
    visit: ListedVisit;
    stage: StageTab;
    times: Option[];
    today: string;
}) {
    const sales = [visit.sales, stage === 'waiting' && visit.since]
        .filter(Boolean)
        .join(', ');

    return (
        <li className="flex items-start rounded-md border border-neutral-200">
            <VisitActions
                visit={visit}
                stage={stage}
                times={times}
                today={today}
            >
                <span className="block font-semibold">{visit.client}</span>
                <span className="block text-[13px] text-quiet">
                    {visit.about}
                </span>
                <span className="mt-2 block font-semibold">
                    {visit.day} at {visit.time}
                    {visit.soon && `, ${visit.soon}`}
                </span>
                {sales && (
                    <span className="block text-[13px] text-quiet">
                        {sales}
                    </span>
                )}
                <span className="mt-2 block">
                    <Badge {...visit.status} />
                </span>
            </VisitActions>
        </li>
    );
}

export default function Visits({
    needsAction,
    waiting,
    confirmed,
    past,
    selected,
    booking,
    times,
    today,
}: Props) {
    const lists: Record<StageTab, ListedVisit[]> = {
        waiting,
        confirmed,
        past: past ?? [],
    };
    const titles: Record<StageTab, string> = {
        waiting: 'Waiting for Sales',
        confirmed: 'Confirmed',
        past: 'Past visits',
    };
    const empty: Record<StageTab, string> = {
        waiting: 'No visit is waiting for Sales.',
        confirmed: 'No confirmed visits yet.',
        past: 'No past visits yet.',
    };
    const toAssign = needsAction.some((visit) => visit.id === selected?.id);
    const selectedTab: StageTab =
        (['waiting', 'confirmed'] as const).find((key) =>
            lists[key].some((visit) => visit.id === selected?.id),
        ) ?? 'waiting';
    const [tab, setTab] = useState<StageTab>(past ? 'past' : selectedTab);
    const [isBooking, setIsBooking] = useState(false);
    // Closing a window takes what it opened for out of the address.
    const leave = () =>
        router.get(visitsPage(), {}, { preserveScroll: true, replace: true });
    const book = (size: 'base' | 'bar') => {
        const label = (
            <>
                <Plus aria-hidden={true} className="size-4" />
                Book for a client
            </>
        );

        return booking ? (
            <StaffButton size={size} onClick={() => setIsBooking(true)}>
                {label}
            </StaffButton>
        ) : (
            <Link href={create()} className={staffButton({ size })}>
                {label}
            </Link>
        );
    };

    return (
        <>
            <Head title="Showroom visits" />
            <PageHead title="Showroom visits" action={book('base')}>
                <span className="max-lg:sr-only">
                    Claim the client’s lead, then choose the sales person. They
                    approve the visit.
                </span>
            </PageHead>

            <section
                aria-labelledby="needs-action"
                className="flex flex-col gap-3 lg:mb-9 lg:gap-4"
            >
                <div className="flex min-h-7 items-center gap-2.5 max-lg:justify-between">
                    <h2
                        id="needs-action"
                        className="text-lg font-semibold tracking-[-0.02em] lg:text-xl"
                    >
                        Needs action
                    </h2>
                    {needsAction.length > 0 && (
                        <Badge
                            label={`${needsAction.length} waiting`}
                            tone="amber"
                        />
                    )}
                </div>
                {needsAction.length === 0 ? (
                    <div className="rounded-md border border-neutral-200">
                        <EmptyRow>
                            Nothing to do. New visits show up here.
                        </EmptyRow>
                    </div>
                ) : (
                    <ul className="flex flex-col gap-3 lg:grid lg:grid-cols-[repeat(auto-fill,minmax(240px,1fr))] lg:gap-4">
                        {needsAction.map((visit) => (
                            <ActionCard key={visit.id} visit={visit} />
                        ))}
                    </ul>
                )}
            </section>

            <nav
                aria-label="Visits by stage"
                className="-mx-4 flex gap-2 overflow-x-auto px-4 lg:hidden"
            >
                {(['waiting', 'confirmed'] as const).map((key) => (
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

            <div className="flex flex-col gap-6">
                <div className="hidden min-w-0 flex-col gap-6 lg:flex">
                    <VisitTable
                        title={titles.waiting}
                        visits={waiting}
                        stage="waiting"
                        times={times}
                        today={today}
                        empty={empty.waiting}
                    />
                    <VisitTable
                        title={titles.confirmed}
                        visits={confirmed}
                        stage="confirmed"
                        times={times}
                        today={today}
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
                            stage="past"
                            times={times}
                            today={today}
                            empty={empty.past}
                        />
                    )}
                </div>

                <ul className="flex flex-col gap-4 empty:hidden lg:hidden">
                    {lists[tab].map((visit) => (
                        <VisitCard
                            key={visit.id}
                            visit={visit}
                            stage={tab}
                            times={times}
                            today={today}
                        />
                    ))}
                </ul>
                {lists[tab].length === 0 && (
                    <p className="text-quiet lg:hidden">{empty[tab]}</p>
                )}
            </div>

            {booking && (isBooking || booking.client !== null) && (
                <BookVisitWindow
                    key={booking.client}
                    booking={booking}
                    times={times}
                    today={today}
                    onClose={() => {
                        setIsBooking(false);

                        if (booking.client !== null) {
                            leave();
                        }
                    }}
                />
            )}
            {booking && selected?.asked && toAssign && (
                <AssignVisit
                    key={selected.id}
                    visit={selected}
                    onClose={leave}
                />
            )}
            {selected?.asked && !(booking && toAssign) && (
                <VisitDialog
                    key={selected.id}
                    visit={selected}
                    times={times}
                    today={today}
                />
            )}

            <ActionBar>{book('bar')}</ActionBar>
        </>
    );
}

Visits.layout = {
    breadcrumbs: [{ title: 'Showroom visits', href: visitsPage() }],
};
