import { useForm } from '@inertiajs/react';
import { Clock } from 'lucide-react';
import { useState } from 'react';
import { ClientAskForm } from '@/components/client-ask-form';
import {
    ScheduleDialog,
    windowButtons,
} from '@/components/staff/calendar-window';
import { StaffButton } from '@/components/staff/ui';
import { store } from '@/routes/client/schedules';

export type ClientSchedule = {
    id: number;
    reference: string;
    title: string;
    sent: string;
    /** The date it would replace is null when that did not change. */
    rows: { label: string; value: string | null; before: string | null }[];
    /** It would replace dates they approved before. */
    is_new: boolean;
    /** What they said includes the date they prefer. */
    answer: { approved: boolean; day: string; said: string | null } | null;
    /** Why they can no longer be answered. */
    closed: string | null;
};

/** Where a client approves the dates of their inquiry, or asks for another date. */
export function ClientScheduleDialog({
    schedule,
    today,
    onClose,
}: {
    schedule: ClientSchedule;
    today: string;
    onClose: () => void;
}) {
    const { answer, closed, is_new: isNew, reference, rows } = schedule;
    const [isAsking, setIsAsking] = useState(false);
    const form = useForm({ decision: 'approved' });
    const canAnswer = !answer && !closed;
    // The first row is always the delivery or the pickup.
    const delivery = rows[0];

    const url = store.url({ inquiry: reference, schedule: schedule.id });

    const shared = {
        name: 'Your schedule',
        badge: canAnswer && (
            <span className="inline-flex min-h-7 items-center gap-1.5 rounded border-2 border-dashed border-neutral-600 px-2.5 py-0.5 text-[13px] font-semibold">
                <Clock aria-hidden={true} className="size-3.5" />
                Waiting for you
            </span>
        ),
        onClose,
    };

    if (isAsking) {
        return (
            <ScheduleDialog
                {...shared}
                title="Ask for another date?"
                text={`${schedule.title}, ${reference}`}
                rows={[[`${delivery.label} now`, delivery.value]]}
            >
                <ClientAskForm
                    url={url}
                    dateLabel={`Preferred ${delivery.label.toLowerCase()} date (required)`}
                    today={today}
                    note="We plan around the date you prefer and send you new dates to approve."
                    onBack={() => setIsAsking(false)}
                />
            </ScheduleDialog>
        );
    }

    return (
        <ScheduleDialog
            {...shared}
            title={
                !canAnswer
                    ? 'Your schedule'
                    : isNew
                      ? 'Approve your new schedule?'
                      : 'Approve your schedule?'
            }
            text={`${schedule.title}, ${reference}, sent ${schedule.sent}`}
            rows={rows.map(({ label, value, before }) => [
                label,
                before ? (
                    <>
                        {value}
                        <span className="block text-[13px] font-normal text-quiet">
                            Before: {before}
                        </span>
                    </>
                ) : (
                    value
                ),
            ])}
            note={
                answer
                    ? answer.approved
                        ? `You approved these dates on ${answer.day}.`
                        : `You asked for another date on ${answer.day}: “${answer.said}” We will send you new dates.`
                    : (closed ??
                      (isNew
                          ? 'The dates you approved before stay in place until you approve the new ones.'
                          : 'Work starts only after you approve the dates.'))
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
                            Approve these dates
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
