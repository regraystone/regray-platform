import { Link, router } from '@inertiajs/react';
import { CalendarDays, Check, Clock, Undo2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { StaffButton, staffButton } from '@/components/staff/ui';
import { visited } from '@/routes/sales/site-visits';
import { attendance } from '@/routes/sales/visits';
import type { WaitingVisit } from '@/types/sales';

const icons = {
    answer: CalendarDays,
    attendance: Clock,
    visited: Clock,
    move: Undo2,
};

/** The bars above the calendar, one for each visit that waits for the user. */
export function WaitingVisits({
    visits,
    href,
}: {
    visits: WaitingVisit[];
    /** The address that opens a visit in its modal. */
    href: (query: { visit: number } | { site: number }) => string;
}) {
    if (visits.length === 0) {
        return null;
    }

    return (
        <ul
            aria-label="Waiting for you"
            className="flex flex-col gap-2 lg:mb-6"
        >
            {visits.map((visit) => {
                const Icon = icons[visit.kind];

                return (
                    <li
                        key={`${visit.kind}-${visit.id}`}
                        className="flex flex-wrap items-center gap-x-3.5 gap-y-2.5 rounded-md border border-amber-500 bg-amber-50 py-2 pr-2.5 pl-4"
                    >
                        <div className="flex min-w-0 flex-[1_1_300px] items-center gap-3">
                            <Icon
                                aria-hidden={true}
                                className="size-[18px] shrink-0 text-amber-800"
                            />
                            <p className="min-w-0">
                                <strong>{visit.title}</strong> {visit.text}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Actions visit={visit} href={href} />
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}

function Actions({
    visit,
    href,
}: {
    visit: WaitingVisit;
    href: (query: { visit: number } | { site: number }) => string;
}): ReactNode {
    const markAttendance = (came: boolean) =>
        router.post(attendance(visit.id), { came }, { preserveScroll: true });

    switch (visit.kind) {
        case 'answer':
            return (
                <Link
                    href={href({ visit: visit.id })}
                    preserveScroll
                    className={staffButton({ size: 'tap' })}
                >
                    Confirm visit
                </Link>
            );
        case 'attendance':
            return (
                <>
                    <StaffButton
                        variant="outline"
                        size="tap"
                        onClick={() => markAttendance(false)}
                    >
                        Did not come
                    </StaffButton>
                    <StaffButton
                        size="tap"
                        onClick={() => markAttendance(true)}
                    >
                        <Check aria-hidden={true} className="size-4" />
                        Attended
                    </StaffButton>
                </>
            );
        case 'visited':
            return (
                <StaffButton
                    size="tap"
                    onClick={() =>
                        router.post(
                            visited(visit.id),
                            {},
                            { preserveScroll: true },
                        )
                    }
                >
                    <Check aria-hidden={true} className="size-4" />
                    Site visited
                </StaffButton>
            );
        case 'move':
            return (
                <Link
                    href={href({ site: visit.id })}
                    preserveScroll
                    className={staffButton({ size: 'tap' })}
                >
                    Change date
                </Link>
            );
    }
}
