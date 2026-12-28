import { useForm } from '@inertiajs/react';
import {
    ScheduleDialog,
    StandingBadge,
    windowButtons,
} from '@/components/staff/calendar-window';
import { Field, inputClass, StaffButton } from '@/components/staff/ui';
import { approve, attendance, decline } from '@/routes/sales/visits';
import type { ShowroomVisitBrief } from '@/types/sales';

export type ShowroomAnswer = 'approve' | 'decline' | 'attended' | 'missed';

/** Asks once more before an answer to a showroom visit is sent. Declining needs a reason. */
export function ShowroomAnswerDialog({
    visit,
    answer,
    onBack,
    onDone,
}: {
    visit: ShowroomVisitBrief;
    answer: ShowroomAnswer;
    onBack: () => void;
    onDone: () => void;
}) {
    const owner = visit.owner ?? 'Marketing';
    const told = visit.has_account
        ? `${visit.client} and ${owner} are told`
        : `${owner} is told`;
    const { title, confirm, note } = {
        approve: {
            title: `Approve ${visit.client}’s visit?`,
            confirm: 'Approve visit',
            note: `${told} that you will meet ${visit.has_account ? 'them' : visit.client} at the showroom.${visit.has_account ? '' : ' The client has no account, so tell them by phone.'}`,
        },
        decline: {
            title: `Decline ${visit.client}’s visit?`,
            confirm: 'Decline visit',
            note: `It goes back to ${owner} with your reason, to choose someone else. The client is not told.`,
        },
        attended: {
            title: `Did ${visit.client} attend?`,
            confirm: 'Yes, attended',
            note: 'The visit is marked as attended. You cannot change this later.',
        },
        missed: {
            title: `${visit.client} did not come?`,
            confirm: 'Yes, did not come',
            note: `The visit is marked as cancelled, and ${told}. You cannot change this later.`,
        },
    }[answer];
    const form = useForm({ reason: '', came: answer === 'attended' });
    const isAnswer = answer === 'approve' || answer === 'decline';
    const action = {
        approve: approve(visit.id),
        decline: decline(visit.id),
        attended: attendance(visit.id),
        missed: attendance(visit.id),
    }[answer];

    return (
        <ScheduleDialog
            kind="showroom"
            badge={
                <StandingBadge
                    kind="showroom"
                    state={isAnswer ? 'waiting' : 'attention'}
                    word={isAnswer ? 'Waiting' : 'To mark'}
                />
            }
            title={title}
            text={visit.inquiry ?? 'No inquiry yet'}
            rows={[
                ['When', visit.hours],
                ['Assigned by', visit.owner && `${visit.owner}, Marketing`],
                ['Your day', answer === 'approve' && visit.day],
            ]}
            onClose={onBack}
        >
            <form
                className="flex flex-col gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(action, {
                        preserveScroll: true,
                        onSuccess: onDone,
                    });
                }}
            >
                {answer === 'decline' && (
                    <Field
                        id="reason"
                        label="Why can’t you take it? (required)"
                        error={form.errors.reason}
                    >
                        <textarea
                            id="reason"
                            rows={3}
                            required
                            maxLength={1000}
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            aria-invalid={!!form.errors.reason}
                            className={inputClass}
                        />
                    </Field>
                )}
                <p className="rounded-md bg-neutral-100 px-3 py-2.5">{note}</p>
                <div className={windowButtons}>
                    <StaffButton variant="outline" size="tap" onClick={onBack}>
                        Back
                    </StaffButton>
                    <StaffButton
                        type="submit"
                        size="tap"
                        disabled={
                            form.processing ||
                            (answer === 'decline' && !form.data.reason.trim())
                        }
                        className={
                            answer === 'decline' || answer === 'missed'
                                ? 'border-red-700 bg-red-700 hover:bg-red-800'
                                : undefined
                        }
                    >
                        {confirm}
                    </StaffButton>
                </div>
            </form>
        </ScheduleDialog>
    );
}
