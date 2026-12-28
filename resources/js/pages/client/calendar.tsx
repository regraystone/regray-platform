import { Head, Link, router } from '@inertiajs/react';
import { CalendarDays, Clock } from 'lucide-react';
import { ClientScheduleDialog } from '@/components/client-schedule-dialog';
import type { ClientSchedule } from '@/components/client-schedule-dialog';
import { ClientVisitDialog } from '@/components/client-visit-dialog';
import type { ClientVisit } from '@/components/client-visit-dialog';
import { PageHead, staffButton } from '@/components/staff/ui';
import { VisitCalendar } from '@/components/staff/visit-calendar';
import { showroom } from '@/routes';
import { calendar as calendarPage } from '@/routes/client';
import type { CalendarData } from '@/types/calendar';

type Props = {
    calendar: CalendarData;
    /** The inquiries whose dates wait for the client's answer. */
    waiting: { reference: string; title: string }[];
    /** The site visits that wait for it. */
    visits: { id: number; reference: string; title: string; when: string }[];
    /** The one the address asks for, in a window over the calendar. */
    schedule: ClientSchedule | null;
    visit: ClientVisit | null;
    /** The first day they can ask for. */
    today: string;
    /** Nothing in any month. */
    is_empty: boolean;
};

export default function Calendar({
    calendar,
    waiting,
    visits,
    schedule,
    visit,
    today,
    is_empty,
}: Props) {
    const { day } = calendar;
    const close = () =>
        router.replace({
            url: calendarPage.url({ query: { day } }),
            props: (props) => ({ ...props, schedule: null, visit: null }),
            preserveScroll: true,
            preserveState: true,
        });

    return (
        <>
            <Head title="Calendar" />
            <PageHead title="Calendar">
                Your visits, deliveries, project days and target dates.
            </PageHead>

            {waiting.length + visits.length > 0 && (
                <ul
                    aria-label="Waiting for you"
                    className="flex flex-col gap-3 lg:mb-6"
                >
                    {waiting.map(({ reference, title }) => (
                        <Notice
                            key={reference}
                            title={`New dates for ${title}`}
                            reference={reference}
                            waits="wait for your answer"
                            text="Approve them, or ask for another date."
                            button="Check the dates"
                            href={calendarPage.url({
                                query: { schedule: reference, day },
                            })}
                        />
                    ))}
                    {visits.map(({ id, reference, title, when }) => (
                        <Notice
                            key={id}
                            title={`The site visit for ${title}`}
                            reference={reference}
                            waits="waits for your answer"
                            text={`${when}. Confirm it, or ask for another date.`}
                            button="Check the visit"
                            href={calendarPage.url({
                                query: { visit: id, day },
                            })}
                        />
                    ))}
                </ul>
            )}

            {is_empty ? (
                <section
                    aria-label="Calendar"
                    className="flex flex-col items-center gap-2 rounded-md border border-neutral-200 px-6 py-[72px] text-center"
                >
                    <CalendarDays
                        aria-hidden={true}
                        strokeWidth={1.5}
                        className="size-8 text-quiet"
                    />
                    <h2 className="mt-2 font-display text-xl font-normal">
                        Nothing is scheduled yet
                    </h2>
                    <p className="max-w-md text-quiet">
                        Your visits, deliveries and project days will show here.
                        Come and see our stones at the showroom.
                    </p>
                    <Link
                        href={showroom()}
                        className={staffButton({
                            size: 'tap',
                            className: 'mt-4',
                        })}
                    >
                        Book a showroom visit
                    </Link>
                </section>
            ) : (
                <VisitCalendar calendar={calendar} />
            )}

            {schedule && (
                <ClientScheduleDialog
                    key={schedule.id}
                    schedule={schedule}
                    today={today}
                    onClose={close}
                />
            )}
            {visit && (
                <ClientVisitDialog
                    key={visit.id}
                    visit={visit}
                    today={today}
                    onClose={close}
                />
            )}
        </>
    );
}

/** Something above the calendar that waits for the client's answer. */
function Notice({
    title,
    reference,
    waits,
    text,
    button,
    href,
}: {
    title: string;
    reference: string;
    waits: string;
    text: string;
    button: string;
    href: string;
}) {
    return (
        <li className="flex flex-col justify-between gap-x-6 gap-y-4 rounded-md border border-neutral-900 bg-neutral-100 p-4 sm:flex-row sm:items-center lg:p-5">
            <div className="flex gap-3">
                <Clock aria-hidden={true} className="mt-0.5 size-5 shrink-0" />
                <div>
                    <h2 className="font-sans text-base font-semibold">
                        {title},{' '}
                        <span className="whitespace-nowrap">{reference}</span>,{' '}
                        {waits}
                    </h2>
                    <p className="text-sm text-neutral-600">{text}</p>
                </div>
            </div>
            <Link
                href={href}
                preserveScroll
                className={staffButton({ size: 'tap', className: 'shrink-0' })}
            >
                {button}
            </Link>
        </li>
    );
}

Calendar.layout = {
    breadcrumbs: [{ title: 'Calendar', href: calendarPage() }],
};
