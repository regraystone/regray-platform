import { useState } from 'react';
import {
    ScheduleDialog,
    StandingBadge,
    windowButtons,
} from '@/components/staff/calendar-window';
import { ShowroomAnswerDialog } from '@/components/staff/showroom-answer-dialog';
import type { ShowroomAnswer } from '@/components/staff/showroom-answer-dialog';
import { Badge, StaffButton } from '@/components/staff/ui';
import type { ShowroomVisit } from '@/types/sales';

/** A showroom visit of the user: to approve or decline it, to mark who came, or only to read. */
export function ShowroomVisitDialog({
    visit,
    onClose,
}: {
    visit: ShowroomVisit;
    onClose: () => void;
}) {
    const [answer, setAnswer] = useState<ShowroomAnswer | null>(null);

    if (answer) {
        return (
            <ShowroomAnswerDialog
                visit={visit}
                answer={answer}
                onBack={() => setAnswer(null)}
                onDone={onClose}
            />
        );
    }

    return (
        <ScheduleDialog
            kind="showroom"
            badge={
                visit.can_answer || visit.can_mark ? (
                    <StandingBadge
                        kind="showroom"
                        state={visit.can_answer ? 'waiting' : 'attention'}
                        word={visit.can_answer ? 'Waiting' : 'To mark'}
                    />
                ) : (
                    <Badge {...visit.status} />
                )
            }
            title={visit.can_mark ? `Did ${visit.client} come?` : visit.client}
            text={visit.inquiry ?? 'No inquiry yet'}
            rows={[
                ['When', visit.hours],
                ['Notes', visit.notes],
                [
                    'Assigned by',
                    [visit.owner, visit.assigned].filter(Boolean).join(', '),
                ],
                ['Your day', visit.day],
            ]}
            onClose={onClose}
        >
            <div className={windowButtons}>
                <StaffButton variant="outline" size="tap" onClick={onClose}>
                    Close
                </StaffButton>
                {visit.can_answer && (
                    <>
                        <StaffButton
                            variant="danger"
                            size="tap"
                            onClick={() => setAnswer('decline')}
                        >
                            Decline
                        </StaffButton>
                        <StaffButton
                            size="tap"
                            onClick={() => setAnswer('approve')}
                        >
                            Approve visit
                        </StaffButton>
                    </>
                )}
                {visit.can_mark && (
                    <>
                        <StaffButton
                            variant="outline"
                            size="tap"
                            onClick={() => setAnswer('missed')}
                        >
                            Did not come
                        </StaffButton>
                        <StaffButton
                            size="tap"
                            onClick={() => setAnswer('attended')}
                        >
                            Attended
                        </StaffButton>
                    </>
                )}
            </div>
        </ScheduleDialog>
    );
}
