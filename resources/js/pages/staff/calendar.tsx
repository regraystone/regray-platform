import { Head } from '@inertiajs/react';
import { PageHead } from '@/components/staff/ui';
import { VisitCalendar } from '@/components/staff/visit-calendar';
import { calendar as calendarPage } from '@/routes/staff';
import type { CalendarData } from '@/types/calendar';

export default function Calendar({
    calendar,
    intro,
}: {
    calendar: CalendarData;
    /** Whose schedules its role sees. */
    intro: string;
}) {
    return (
        <>
            <Head title="Calendar" />
            <PageHead title="Calendar">{intro}</PageHead>
            <VisitCalendar calendar={calendar} />
        </>
    );
}

Calendar.layout = {
    breadcrumbs: [{ title: 'Calendar', href: calendarPage() }],
};
