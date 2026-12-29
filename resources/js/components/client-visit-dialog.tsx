import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { ClientAskForm } from '@/components/client-ask-form';
import {
    ScheduleDialog,
    StandingBadge,
    windowButtons,
} from '@/components/staff/calendar-window';
import { StaffButton } from '@/components/staff/ui';
import { store } from '@/routes/client/visits';
import type { Option } from '@/types/marketing';

export type ClientVisit = {
    id: number;
    reference: string;
    title: string;
    when: string;
    where: string | null;
    /** What they said includes the date they prefer. */
    answer: { confirmed: boolean; day: string; said: string | null } | null;
    /** Why it can no longer be answered. */
    closed: string | null;
    times: Option[];
};

/** Where a client confirms a site visit, or asks for another date. */
export function ClientVisitDialog({
    visit,
    today,
    onClose,
}: {
    visit: ClientVisit;
    today: string;
    onClose: () => void;
}) {
    const { answer, closed } = visit;
    const [isAsking, setIsAsking] = useState(false);
    const form = useForm({ decision: 'confirmed' });
    const canAnswer = !answer && !closed;
    const url = store.url(visit.id);

    const shared = {
        kind: 'site' as const,
        badge: canAnswer && (
            <StandingBadge kind="site" state="waiting" word="Waiting for you" />
        ),
        text: `${visit.title}, ${visit.reference}`,
        onClose,
    };

    if (isAsking) {
        return (
            <ScheduleDialog
                {...shared}
                title="Ask for another date?"
                rows={[['Date now', visit.when]]}
            >
                <ClientAskForm
                    url={url}
                    dateLabel="Preferred date (required)"
                    today={today}
                    times={visit.times}
                    note="We check if we can come on that date, then ask you to confirm it."
                    onBack={() => setIsAsking(false)}
                />
            </ScheduleDialog>
        );
    }

    return (
        <ScheduleDialog
            {...shared}
            title={canAnswer ? 'Confirm your site visit?' : 'Your site visit'}
            rows={[
                ['When', visit.when],
                ['Where', visit.where],
            ]}
            note={
                closed ??
                (answer
                    ? answer.confirmed
                        ? `You confirmed this visit on ${answer.day}.`
                        : `You asked for another date on ${answer.day}: “${answer.said}” We will send you a new date.`
                    : 'We come to measure and talk about the work. The visit goes ahead only after you confirm.')
            }
        >
            <div className={windowButtons}>
                {canAnswer ? (
                    <>
                        <StaffButton
                            variant="outline"
                            size="tap"
                            disabled={form.processing}
                            onClick={() => setIsAsking(true)}
                        >
                            Ask for another date
                        </StaffButton>
                        <StaffButton
                            size="tap"
                            disabled={form.processing}
                            onClick={() =>
                                form.post(url, { preserveScroll: true })
                            }
                        >
                            Confirm visit
                        </StaffButton>
                    </>
                ) : (
                    <StaffButton variant="outline" size="tap" onClick={onClose}>
                        Close
                    </StaffButton>
                )}
            </div>
        </ScheduleDialog>
    );
}
