import { useState } from 'react';
import {
    ScheduleDialog,
    windowButtons,
} from '@/components/staff/calendar-window';
import {
    SiteVisitAnswerDialog,
    SiteVisitBadge,
} from '@/components/staff/site-visit-answer-dialog';
import type { SiteVisitAnswer } from '@/components/staff/site-visit-answer-dialog';
import { StaffButton } from '@/components/staff/ui';
import type { Option } from '@/types/marketing';
import type { SiteVisitRow } from '@/types/sales';

/** A site visit: how it stands, and what Sales can still do with it. Only the client confirms it. */
export function SiteVisitDialog({
    visit,
    times,
    durations,
    onClose,
}: {
    visit: SiteVisitRow;
    times: Option[];
    durations: Option[];
    onClose: () => void;
}) {
    const [answer, setAnswer] = useState<SiteVisitAnswer | null>(null);

    if (answer) {
        return (
            <SiteVisitAnswerDialog
                visit={visit}
                answer={answer}
                times={times}
                durations={durations}
                onBack={() => setAnswer(null)}
                onDone={onClose}
            />
        );
    }

    return (
        <ScheduleDialog
            kind="site"
            badge={<SiteVisitBadge visit={visit} />}
            title={
                visit.can_mark
                    ? `Did you visit ${visit.client}’s site?`
                    : visit.client
            }
            text={`${visit.reference}, ${visit.title}`}
            rows={[
                ['When', visit.when],
                ['Where', visit.address],
                ['With', visit.draftsman],
                ['Client prefers', visit.prefers],
                ['Their reason', visit.reason],
            ]}
            note={visit.note}
            onClose={onClose}
        >
            <div className={windowButtons}>
                <StaffButton variant="outline" size="tap" onClick={onClose}>
                    Close
                </StaffButton>
                {visit.can_change && (
                    <>
                        <StaffButton
                            variant="danger"
                            size="tap"
                            onClick={() => setAnswer('cancel')}
                        >
                            Cancel visit
                        </StaffButton>
                        <StaffButton
                            variant={visit.can_mark ? 'outline' : 'solid'}
                            size="tap"
                            onClick={() => setAnswer('move')}
                        >
                            Change date
                        </StaffButton>
                    </>
                )}
                {visit.can_mark && (
                    <StaffButton
                        size="tap"
                        onClick={() => setAnswer('visited')}
                    >
                        Site visited
                    </StaffButton>
                )}
            </div>
        </ScheduleDialog>
    );
}
