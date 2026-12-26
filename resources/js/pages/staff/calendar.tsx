import { Head } from '@inertiajs/react';
import { PageHead } from '@/components/staff/ui';
import { VisitCalendar } from '@/components/staff/visit-calendar';
import { calendar as calendarPage } from '@/routes/staff';
import type { CalendarData } from '@/types/calendar';

export default function Calendar({ calendar }: { calendar: CalendarData }) {
    return (
        <>
            <Head title="Calendar" />
            <PageHead title="Calendar">
                Visits, deliveries, installations and target dates in one place.
                You see the inquiries and leads you can open.
            </PageHead>
            <VisitCalendar calendar={calendar} />
        </>
    );
}

Calendar.layout = {
    breadcrumbs: [{ title: 'Calendar', href: calendarPage() }],
};
