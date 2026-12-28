import { useForm } from '@inertiajs/react';
import {
    ScheduleDialog,
    StandingBadge,
    windowButtons,
} from '@/components/staff/calendar-window';
import { SiteVisitTimeFields } from '@/components/staff/site-visit-time-fields';
import { Badge, Field, inputClass, StaffButton } from '@/components/staff/ui';
import { cancel, update, visited } from '@/routes/sales/site-visits';
import type { Option } from '@/types/marketing';
import type { SiteVisitRow } from '@/types/sales';

export type SiteVisitAnswer = 'visited' | 'move' | 'cancel';

/** How a site visit stands. One that waits for Sales is marked, as on the calendar. */
export function SiteVisitBadge({ visit }: { visit: SiteVisitRow }) {
    return visit.can_mark || visit.needs_date ? (
        <StandingBadge
            kind="site"
            state="attention"
            word={visit.can_mark ? 'To mark' : visit.status.label}
        />
    ) : (
        <Badge {...visit.status} />
    );
}

/** Marks a site visit, changes its date or cancels it. The last two need a reason. */
export function SiteVisitAnswerDialog({
    visit,
    answer,
    times,
    durations,
    onBack,
    onDone,
}: {
    visit: SiteVisitRow;
    answer: SiteVisitAnswer;
    times: Option[];
    durations: Option[];
    onBack: () => void;
    onDone: () => void;
}) {
    const { client, draftsman, has_account: hasAccount } = visit;
    const told = [hasAccount && client, draftsman]
        .filter(Boolean)
        .join(' and ');
    const byPhone = hasAccount
        ? ''
        : ' The client has no account, so tell them by phone.';
    const { title, confirm, note, action } = {
        visited: {
            title: `Did you visit ${client}’s site?`,
            confirm: 'Yes, visited',
            note: `The visit is marked as done${visit.moves_inquiry ? ', and the inquiry moves to Site visited' : ''}. You cannot change this later.`,
            action: visited(visit.id),
        },
        move: {
            title: `Change the date of ${client}’s visit?`,
            confirm: 'Change date',
            note: hasAccount
                ? `${client} is asked to confirm the new date${draftsman ? `, and ${draftsman} is told` : ''}.`
                : `${draftsman ? `${draftsman} is told.` : ''}${byPhone} The Records Coordinator records their answer.`.trim(),
            action: update(visit.id),
        },
        cancel: {
            title: `Cancel ${client}’s site visit?`,
            confirm: 'Cancel visit',
            note: `${told && `${told} ${hasAccount && draftsman ? 'are' : 'is'} told, with your reason.`}${byPhone}`.trim(),
            action: cancel(visit.id),
        },
    }[answer];
    const form = useForm({
        date: visit.date,
        time: visit.time,
        minutes: String(visit.minutes),
        reason: '',
    });
    const needsReason = answer !== 'visited';

    return (
        <ScheduleDialog
            kind="site"
            badge={<SiteVisitBadge visit={visit} />}
            title={title}
            text={`${visit.reference}, ${visit.title}`}
            rows={[
                [answer === 'move' ? 'Date now' : 'When', visit.when],
                ['With', draftsman],
                ['Client prefers', visit.prefers],
                ['Their reason', visit.reason],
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
                {answer === 'move' && (
                    <SiteVisitTimeFields
                        values={form.data}
                        times={times}
                        durations={durations}
                        errors={form.errors}
                        dateLabel="New date"
                        onChange={(changes) => {
                            form.clearErrors('date', 'time', 'minutes');
                            form.setData((current) => ({
                                ...current,
                                ...changes,
                            }));
                        }}
                    />
                )}
                {needsReason && (
                    <Field
                        id="reason"
                        label={`${answer === 'move' ? 'Why is it moved?' : 'Why is it cancelled?'} (required)`}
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
                            (needsReason && !form.data.reason.trim())
                        }
                        className={
                            answer === 'cancel'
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
