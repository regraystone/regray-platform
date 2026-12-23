import { Field, inputClass } from '@/components/staff/ui';
import { VisitTimeFields } from '@/components/staff/visit-time-fields';
import type { Option } from '@/types/marketing';

type Booking = { date: string; time: string; notes: string };

/** What booking a showroom visit asks for. */
export function BookVisitFields({
    data,
    errors,
    times,
    today,
    hasAccount,
    closed,
    onChange,
}: {
    data: Booking;
    errors: Partial<Record<keyof Booking, string>>;
    times: Option[];
    today: string;
    hasAccount: boolean;
    /** The next closed days, where no box beside it lists them. */
    closed?: string;
    onChange: (changes: Partial<Booking>) => void;
}) {
    return (
        <>
            <div className="flex flex-col gap-2">
                <VisitTimeFields
                    date={data.date}
                    time={data.time}
                    times={times}
                    today={today}
                    errors={errors}
                    onChange={onChange}
                />
                {closed && (
                    <p className="text-[13px] text-quiet">
                        <span className="font-semibold text-neutral-950">
                            Next closed days:
                        </span>{' '}
                        {closed}
                    </p>
                )}
            </div>
            <Field
                id="notes"
                label="What they want to see"
                optional
                error={errors.notes}
            >
                <textarea
                    id="notes"
                    rows={3}
                    maxLength={1000}
                    value={data.notes}
                    onChange={(event) =>
                        onChange({ notes: event.target.value })
                    }
                    className={inputClass}
                />
            </Field>
            <p
                className={
                    closed === undefined
                        ? 'text-[13px] text-quiet'
                        : 'rounded-md bg-neutral-100 px-4 py-3 text-sm'
                }
            >
                A visit takes one hour. Next, you pick the sales person who will
                meet them.
                {!hasAccount &&
                    ' They have no account, so tell them the time yourself.'}
            </p>
        </>
    );
}
