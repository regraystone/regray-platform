import { useForm } from '@inertiajs/react';
import { windowButtons } from '@/components/staff/calendar-window';
import { Field, inputClass, StaffButton } from '@/components/staff/ui';
import { VisitTimeFields } from '@/components/staff/visit-time-fields';
import type { Option } from '@/types/marketing';

/** The date a client would rather have, and why. A visit also asks for the time. */
export function ClientAskForm({
    url,
    dateLabel,
    today,
    times,
    note,
    onBack,
}: {
    url: string;
    dateLabel: string;
    /** The first day that can be picked. */
    today: string;
    times?: Option[];
    note: string;
    onBack: () => void;
}) {
    const form = useForm({
        decision: 'another_date',
        date: '',
        time: '',
        reason: '',
    });
    const { data, errors } = form;

    return (
        <form
            className="flex flex-col gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(url, { preserveScroll: true });
            }}
        >
            {times ? (
                <VisitTimeFields
                    date={data.date}
                    time={data.time}
                    times={times}
                    today={today}
                    errors={errors}
                    onChange={(changes) =>
                        form.setData((current) => ({ ...current, ...changes }))
                    }
                    dateLabel={dateLabel}
                    timeLabel="Preferred time (required)"
                />
            ) : (
                <Field id="date" label={dateLabel} error={errors.date}>
                    <input
                        id="date"
                        type="date"
                        required
                        min={today}
                        value={data.date}
                        onChange={(event) =>
                            form.setData('date', event.target.value)
                        }
                        aria-invalid={!!errors.date}
                        className={inputClass}
                    />
                </Field>
            )}
            <Field
                id="reason"
                label="Why do you need another date? (required)"
                error={errors.reason}
            >
                <textarea
                    id="reason"
                    rows={3}
                    required
                    maxLength={500}
                    value={data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                    aria-invalid={!!errors.reason}
                    className={inputClass}
                />
            </Field>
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
                        !data.date ||
                        (!!times && !data.time) ||
                        !data.reason.trim()
                    }
                >
                    Send
                </StaffButton>
            </div>
        </form>
    );
}
