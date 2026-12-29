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
    site: SiteVisitRow | null;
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
            query: { day: calendar.day, ...query },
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

    const book = (size: 'tap' | 'base' | 'bar') => (
        <Link
            href={at({ book: 1 })}
            preserveScroll
            className={staffButton({ size })}
        >
            <Plus aria-hidden={true} className="size-4" />
            Book a site visit
        </Link>
    );

    return (
        <>
            <Head title="Calendar" />
            <PageHead
                title="Calendar"
                action={waiting.length === 0 ? book('base') : undefined}
            >
                Your showroom visits, and the schedules of the inquiries
                assigned to you.
            </PageHead>

            <WaitingVisits
                visits={waiting}
                times={times}
                durations={durations}
                action={book('tap')}
            />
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

            {/* Beside the cards when there are any. */}
            {waiting.length === 0 && <ActionBar>{book('bar')}</ActionBar>}
        </>
    );
}

Visits.layout = {
    breadcrumbs: [{ title: 'Calendar', href: visitsPage() }],
};
