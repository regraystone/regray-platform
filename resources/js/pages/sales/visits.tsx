import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { BookSiteVisitDialog } from '@/components/staff/book-site-visit-dialog';
import { ShowroomVisitDialog } from '@/components/staff/showroom-visit-dialog';
import { SiteVisitDialog } from '@/components/staff/site-visit-dialog';
import { ActionBar, PageHead, staffButton } from '@/components/staff/ui';
import { VisitCalendar } from '@/components/staff/visit-calendar';
import { WaitingVisits } from '@/components/staff/waiting-visits';
import { visits as visitsPage } from '@/routes/sales';
import type { CalendarData } from '@/types/calendar';
import type { Option } from '@/types/marketing';
import type {
    ShowroomVisit,
    SiteVisitChoice,
    SiteVisitRow,
    WaitingVisit,
} from '@/types/sales';

type Props = {
    calendar: CalendarData;
    waiting: WaitingVisit[];
    /** What the address opens in a modal, one at a time. */
    showroom: ShowroomVisit | null;
    site: (SiteVisitRow & { needs_date: boolean; note: string | null }) | null;
    booking: { inquiries: SiteVisitChoice[]; picked: string } | null;
    times: Option[];
    durations: Option[];
};

export default function Visits({
    calendar,
    waiting,
    showroom,
    site,
    booking,
    times,
    durations,
}: Props) {
    const at = (query: Record<string, string | number> = {}) =>
        visitsPage.url({
            query: { day: calendar.day, view: calendar.view, ...query },
        });

    // Closing a modal takes it out of the address, without asking the server again.
    const close = () =>
        router.replace<Props>({
            url: at(),
            props: (props) => ({
                ...props,
                showroom: null,
                site: null,
                booking: null,
            }),
            preserveScroll: true,
            preserveState: true,
        });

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
                    <Link
                        href={at({ book: 1 })}
                        preserveScroll
                        className={staffButton()}
                    >
                        {book}
                    </Link>
                }
            >
                Your visits and your clients’ target dates in one place.
            </PageHead>

            <WaitingVisits visits={waiting} href={at} />
            <VisitCalendar calendar={calendar} />

            {showroom && (
                <ShowroomVisitDialog
                    key={showroom.id}
                    visit={showroom}
                    onClose={close}
                />
            )}
            {site && (
                <SiteVisitDialog
                    key={site.id}
                    visit={site}
                    times={times}
                    durations={durations}
                    onClose={close}
                />
            )}
            {booking && (
                <BookSiteVisitDialog
                    {...booking}
                    times={times}
                    durations={durations}
                    onClose={close}
                />
            )}

            <ActionBar>
                <Link
                    href={at({ book: 1 })}
                    preserveScroll
                    className={staffButton({ size: 'bar' })}
                >
                    {book}
                </Link>
            </ActionBar>
        </>
    );
}

Visits.layout = {
    breadcrumbs: [{ title: 'Calendar', href: visitsPage() }],
};
