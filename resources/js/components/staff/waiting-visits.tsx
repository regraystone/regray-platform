import { CalendarDays, Clock, Undo2 } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ShowroomAnswerDialog } from '@/components/staff/showroom-answer-dialog';
import type { ShowroomAnswer } from '@/components/staff/showroom-answer-dialog';
import { SiteVisitAnswerDialog } from '@/components/staff/site-visit-answer-dialog';
import type { SiteVisitAnswer } from '@/components/staff/site-visit-answer-dialog';
import { StaffButton } from '@/components/staff/ui';
import type { Option } from '@/types/marketing';
import type {
    ShowroomVisitBrief,
    SiteVisitRow,
    WaitingVisit,
} from '@/types/sales';

const icons = {
    answer: CalendarDays,
    attendance: Clock,
    visited: Clock,
    move: Undo2,
};

/** The cards above the calendar, one for each visit that waits for the user. */
export function WaitingVisits({
    visits,
    times,
    durations,
    action,
}: {
    visits: WaitingVisit[];
    times: Option[];
    durations: Option[];
    /** Beside the heading. */
    action: ReactNode;
}) {
    const [answering, setAnswering] = useState<{
        visit: ShowroomVisitBrief;
        answer: ShowroomAnswer;
    } | null>(null);
    const [site, setSite] = useState<{
        visit: SiteVisitRow;
        answer: SiteVisitAnswer;
    } | null>(null);

    if (visits.length === 0) {
        return null;
    }

    return (
        <section
            aria-labelledby="waiting-for-you"
            className="flex flex-col gap-3 lg:mb-6"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 id="waiting-for-you" className="text-lg font-semibold">
                    Waiting for you
                </h2>
                {action}
            </div>
            <ul className="flex flex-col gap-3 lg:grid lg:grid-cols-2 xl:grid-cols-4">
                {visits.map((visit) => {
                    const Icon = icons[visit.kind];

                    return (
                        <li
                            key={`${visit.kind}-${visit.id}`}
                            className="flex flex-col gap-3 rounded-md border border-neutral-200 p-4"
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
                            <p className="flex-1 text-sm text-quiet">
                                {visit.text}
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <Actions
                                    visit={visit}
                                    onAnswer={(visit, answer) =>
                                        setAnswering({ visit, answer })
                                    }
                                    onSite={(visit, answer) =>
                                        setSite({ visit, answer })
                                    }
                                />
                            </div>
                        </li>
                    );
                })}
            </ul>
            {answering && (
                <ShowroomAnswerDialog
                    {...answering}
                    onBack={() => setAnswering(null)}
                    onDone={() => setAnswering(null)}
                />
            )}
            {site && (
                <SiteVisitAnswerDialog
                    {...site}
                    times={times}
                    durations={durations}
                    onBack={() => setSite(null)}
                    onDone={() => setSite(null)}
                />
            )}
        </section>
    );
}

function Actions({
    visit,
    onAnswer,
    onSite,
}: {
    visit: WaitingVisit;
    onAnswer: (visit: ShowroomVisitBrief, answer: ShowroomAnswer) => void;
    onSite: (visit: SiteVisitRow, answer: SiteVisitAnswer) => void;
}): ReactNode {
    switch (visit.kind) {
        case 'answer':
            return (
                <>
                    <StaffButton
                        variant="outline"
                        size="tap"
                        className="flex-[1_1_auto]"
                        onClick={() => onAnswer(visit.visit, 'decline')}
                    >
                        Decline
                    </StaffButton>
                    <StaffButton
                        size="tap"
                        className="flex-[1_1_auto]"
                        onClick={() => onAnswer(visit.visit, 'approve')}
                    >
                        Approve
                    </StaffButton>
                </>
            );
        case 'attendance':
            return (
                <>
                    <StaffButton
                        variant="outline"
                        size="tap"
                        className="flex-[1_1_auto]"
                        onClick={() => onAnswer(visit.visit, 'missed')}
                    >
                        Did not come
                    </StaffButton>
                    <StaffButton
                        size="tap"
                        className="flex-[1_1_auto]"
                        onClick={() => onAnswer(visit.visit, 'attended')}
                    >
                        Attended
                    </StaffButton>
                </>
            );
        case 'visited':
            return (
                <>
                    <StaffButton
                        size="tap"
                        className="basis-full"
                        onClick={() => onSite(visit.visit, 'visited')}
                    >
                        Site visited
                    </StaffButton>
                    <StaffButton
                        variant="outline"
                        size="tap"
                        className="flex-[1_1_auto]"
                        onClick={() => onSite(visit.visit, 'cancel')}
                    >
                        Cancel
                    </StaffButton>
                    <StaffButton
                        variant="outline"
                        size="tap"
                        className="flex-[1_1_auto]"
                        onClick={() => onSite(visit.visit, 'move')}
                    >
                        Change date
                    </StaffButton>
                </>
            );
        case 'move':
            return (
                <>
                    <StaffButton
                        variant="outline"
                        size="tap"
                        className="flex-[1_1_auto]"
                        onClick={() => onSite(visit.visit, 'cancel')}
                    >
                        Cancel
                    </StaffButton>
                    <StaffButton
                        size="tap"
                        className="flex-[1_1_auto]"
                        onClick={() => onSite(visit.visit, 'move')}
                    >
                        Change date
                    </StaffButton>
                </>
            );
    }
}
