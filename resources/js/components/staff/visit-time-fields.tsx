import { Select } from '@/components/staff/select';
import { Field, inputClass } from '@/components/staff/ui';
import type { Option } from '@/types/marketing';

/** The day and the start time of a visit. */
export function VisitTimeFields({
    date,
    time,
    times,
    today,
    errors,
    onChange,
    dateLabel = 'Date',
    timeLabel = 'Time',
}: {
    date: string;
    time: string;
    times: Option[];
    /** The first day that can be picked. */
    today?: string;
    errors: { date?: string; time?: string };
    onChange: (changes: { date?: string; time?: string }) => void;
    dateLabel?: string;
    timeLabel?: string;
}) {
    return (
        <div className="grid gap-4 lg:grid-cols-2">
            <Field id="visit-date" label={dateLabel} error={errors.date}>
                <input
                    id="visit-date"
                    type="date"
                    required
                    min={today}
                    value={date}
                    onChange={(event) => onChange({ date: event.target.value })}
                    aria-invalid={!!errors.date}
                    className={inputClass}
                />
            </Field>
            <Field id="visit-time" label={timeLabel} error={errors.time}>
                <Select
                    id="visit-time"
                    required
                    value={time}
                    onChange={(event) => onChange({ time: event.target.value })}
                    aria-invalid={!!errors.time}
                >
                    <option value="" disabled>
                        Pick a time
                    </option>
                    {times.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </Select>
            </Field>
        </div>
    );
}
