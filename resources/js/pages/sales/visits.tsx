import { Head, Link, router } from '@inertiajs/react';
import { Check, Plus } from 'lucide-react';
import { useEffect } from 'react';
import { Details } from '@/components/staff/details';
import { ReasonDialog } from '@/components/staff/reason-dialog';
import { SiteVisitCard } from '@/components/staff/site-visit-card';
import {
    ActionBar,
    Badge,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import { VisitCalendar } from '@/components/staff/visit-calendar';
import { cn } from '@/lib/utils';
import { visits as visitsPage } from '@/routes/sales';
import { create, visited } from '@/routes/sales/site-visits';
import { approve, attendance, decline } from '@/routes/sales/visits';
import type { CalendarData } from '@/types/calendar';
import type { Option } from '@/types/marketing';
import type { SiteVisitRow } from '@/types/sales';

type Answer = {
    id: number;
    client: string;
    when: string;
    inquiry: string | null;
    notes: string | null;
    owner: string | null;
    assigned: string | null;
    day: string;
};

type Mark = {
    id: number;
    kind: 'showroom' | 'site';
    client: string;
    when: string;
};

type Props = {
    calendar: CalendarData;
    answer: Answer[];
    mark: Mark[];
    sites: SiteVisitRow[];
    next: { id: number; client: string; when: string; note: string }[];
    times: Option[];
    durations: Option[];
    selected: { visit: number | null; site: number | null };
};

export default function Visits({
    calendar,
    answer,
    mark,
    sites,
    next,
    times,
    durations,
    selected,
}: Props) {
    const target = selected.visit
        ? `visit-${selected.visit}`
        : selected.site
          ? `site-${selected.site}`
          : null;

    // A link from a notification or the calendar goes to that visit's card.
    useEffect(() => {
        if (target) {
            document
                .getElementById(target)
                ?.scrollIntoView({ block: 'center' });
        }
    }, [target]);

    // Two weeks need the whole width, so the cards go below.
    const isWide = calendar.view === 'weeks';
    const book = (
        <>
            <Plus aria-hidden={true} className="size-4" />
            Book a site visit
        </>
    );

    return (
        <>
            <Head title="Calendar" />
            <PageHead
                title="Calendar"
                action={
                    <Link href={create()} className={staffButton()}>
                        {book}
                    </Link>
                }
            >
                Your visits and your clients’ target dates in one place.
            </PageHead>

            <div
                className={cn(
                    'flex flex-col gap-6',
                    !isWide && 'lg:flex-row lg:items-start',
                )}
            >
                <div
                    className={cn(
                        'min-w-0 max-lg:order-2',
                        !isWide && 'lg:flex-1',
                    )}
                >
                    <VisitCalendar calendar={calendar} />
                </div>

                <div
                    className={cn(
                        'flex flex-col gap-6',
                        isWide
                            ? 'lg:grid lg:grid-cols-2 lg:items-start xl:grid-cols-3'
                            : 'lg:w-[340px] lg:shrink-0',
                    )}
                >
                    {answer.map((visit) => (
                        <AnswerCard key={visit.id} visit={visit} />
                    ))}
                    {mark.map((visit) => (
                        <MarkCard
                            key={`${visit.kind}-${visit.id}`}
                            visit={visit}
                        />
                    ))}
                    {sites.map((visit) => (
                        <div
                            key={visit.id}
                            id={`site-${visit.id}`}
                            className="scroll-mt-20"
                        >
                            <SiteVisitCard
                                visit={visit}
                                times={times}
                                durations={durations}
                                showClient
                            />
                        </div>
                    ))}
                    <Panel
                        title="Next at the showroom"
                        bodyClassName="px-4 lg:px-5"
                    >
                        {next.length === 0 && (
                            <p className="py-5 text-sm text-quiet">
                                No showroom visits are coming up.
                            </p>
                        )}
                        <ul className="divide-y divide-neutral-200">
                            {next.map((visit) => (
                                <li
                                    key={visit.id}
                                    id={`visit-${visit.id}`}
                                    className="scroll-mt-20 py-3"
                                >
                                    <p className="font-semibold">
                                        {visit.client}, {visit.when}
                                    </p>
                                    <p className="text-[13px] text-quiet">
                                        {visit.note}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                </div>
            </div>

            <ActionBar>
                <Link href={create()} className={staffButton({ size: 'bar' })}>
                    {book}
                </Link>
            </ActionBar>
        </>
    );
}

/** A showroom visit Marketing gave to the user. */
function AnswerCard({ visit }: { visit: Answer }) {
    return (
        <section
            id={`visit-${visit.id}`}
            aria-label={`${visit.client}’s visit`}
            className="flex scroll-mt-20 flex-col gap-4 rounded-md border-2 border-neutral-900 p-4 lg:p-6"
        >
            <div>
                <Badge label="Waiting for you" tone="amber" />
                <h2 className="mt-2 text-xl font-semibold">{visit.client}</h2>
                <p>{visit.when}</p>
            </div>
            <Details
                rows={[
                    ['Inquiry', visit.inquiry ?? 'None yet'],
                    ['Notes', visit.notes],
                    [
                        'Assigned by',
                        [visit.owner, visit.assigned]
                            .filter(Boolean)
                            .join(', '),
                    ],
                    ['Your day', visit.day],
                ]}
            />
            <div className="flex flex-col gap-3">
                <StaffButton
                    onClick={() =>
                        router.post(
                            approve(visit.id),
                            {},
                            { preserveScroll: true },
                        )
                    }
                >
                    Approve visit
                </StaffButton>
                <ReasonDialog
                    trigger={
                        <StaffButton variant="danger">Decline</StaffButton>
                    }
                    title={`Decline ${visit.client}’s visit?`}
                    description={`It goes back to ${visit.owner ?? 'Marketing'}, to choose someone else. The client is not told.`}
                    label="Why can’t you take it?"
                    confirm={`Send back to ${visit.owner ?? 'Marketing'}`}
                    action={decline(visit.id)}
                />
            </div>
        </section>
    );
}

/** A visit that has started, to say whether it happened. */
function MarkCard({ visit }: { visit: Mark }) {
    const isSite = visit.kind === 'site';
    const post = (came: boolean) =>
        isSite
            ? router.post(visited(visit.id), {}, { preserveScroll: true })
            : router.post(
                  attendance(visit.id),
                  { came },
                  { preserveScroll: true },
              );

    return (
        <section
            id={`${isSite ? 'site' : 'visit'}-${visit.id}`}
            aria-label={visit.client}
            className="flex scroll-mt-20 flex-col gap-3 rounded-md border border-neutral-200 p-4 lg:p-5"
        >
            <div>
                <h2 className="text-base font-semibold">
                    {isSite
                        ? `Did you visit ${visit.client}’s site?`
                        : `Did ${visit.client} come?`}
                </h2>
                <p>{visit.when}</p>
            </div>
            <div className="flex gap-2 lg:flex-col">
                <StaffButton onClick={() => post(true)} className="flex-1">
                    <Check aria-hidden={true} className="size-4" />
                    {isSite ? 'Site visited' : 'Attended'}
                </StaffButton>
                {!isSite && (
                    <StaffButton
                        variant="outline"
                        onClick={() => post(false)}
                        className="flex-1"
                    >
                        Did not come
                    </StaffButton>
                )}
            </div>
        </section>
    );
}

Visits.layout = {
    breadcrumbs: [{ title: 'Calendar', href: visitsPage() }],
};
