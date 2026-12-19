import { Select } from '@/components/staff/select';
import { Field } from '@/components/staff/ui';
import { VisitTimeFields } from '@/components/staff/visit-time-fields';
import type { Option } from '@/types/marketing';

type Values = { date: string; time: string; minutes: string };

/** The day, start and length of a site visit. */
export function SiteVisitTimeFields({
    values,
    times,
    durations,
    errors,
    onChange,
}: {
    values: Values;
    times: Option[];
    durations: Option[];
    errors: Partial<Record<keyof Values, string>>;
    onChange: (changes: Partial<Values>) => void;
}) {
    return (
        <>
            <VisitTimeFields
                date={values.date}
                time={values.time}
                times={times}
                errors={errors}
                onChange={onChange}
            />
            <Field
                id="visit-minutes"
                label="How long it takes"
                error={errors.minutes}
            >
                <Select
                    id="visit-minutes"
                    required
                    value={values.minutes}
                    onChange={(event) =>
                        onChange({ minutes: event.target.value })
                    }
                >
                    {durations.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </Select>
            </Field>
        </>
    );
}
