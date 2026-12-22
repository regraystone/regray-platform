import { Link, router } from '@inertiajs/react';
import { CalendarDays, Check, Clock, Undo2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { Badge, StaffButton, staffButton } from '@/components/staff/ui';
import { visited } from '@/routes/sales/site-visits';
import { attendance } from '@/routes/sales/visits';
import type { WaitingVisit } from '@/types/sales';

const icons = {
    answer: CalendarDays,
    attendance: Clock,
    visited: Clock,
    move: Undo2,
};

/** The cards above the calendar, one for each visit that waits for the user. */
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
        <section
            aria-labelledby="waiting-for-you"
            className="flex flex-col gap-3 lg:mb-9 lg:gap-4"
        >
            <div className="flex min-h-7 items-center gap-2.5 max-lg:justify-between">
                <h2
                    id="waiting-for-you"
                    className="text-lg font-semibold tracking-[-0.02em] lg:text-xl"
                >
                    Waiting for you
                </h2>
                <Badge label={`${visits.length} waiting`} tone="amber" />
            </div>
            <ul className="flex flex-col gap-3 lg:grid lg:grid-cols-[repeat(auto-fill,minmax(240px,1fr))] lg:gap-4">
                {visits.map((visit) => {
                    const Icon = icons[visit.kind];

                    return (
                        <li
                            key={`${visit.kind}-${visit.id}`}
                            className="flex flex-col gap-2.5 rounded-md border border-neutral-200 p-4 lg:gap-3 lg:px-5 lg:py-[18px]"
                        >
                            <div className="flex items-start justify-between gap-2">
                                <h3 className="font-sans font-semibold">
                                    {visit.title}
                                </h3>
                                <Icon
                                    aria-hidden={true}
                                    className="size-[18px] shrink-0 text-amber-800"
                                />
                            </div>
                            <p className="flex-1 text-[13px] text-quiet">
                                {visit.text}
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <Actions visit={visit} href={href} />
                            </div>
                        </li>
                    );
                })}
            </ul>
        </section>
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
                    className={staffButton({
                        size: 'tap',
                        className: 'flex-[1_1_auto]',
                    })}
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
                        className="flex-[1_1_auto]"
                        onClick={() => markAttendance(false)}
                    >
                        Did not come
                    </StaffButton>
                    <StaffButton
                        size="tap"
                        className="flex-[1_1_auto]"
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
                    className="flex-[1_1_auto]"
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
                    className={staffButton({
                        size: 'tap',
                        className: 'flex-[1_1_auto]',
                    })}
                >
                    Change date
                </Link>
            );
    }
}
