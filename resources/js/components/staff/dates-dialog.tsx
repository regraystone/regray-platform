import { useState } from 'react';
import { FormDialog } from '@/components/staff/supply-window';
import { Field, inputClass } from '@/components/staff/ui';

/** The day some days ago, as the address writes it, in Manila like the server. */
export const daysAgo = (days: number) =>
    new Date(Date.now() - days * 86_400_000).toLocaleDateString('sv-SE', {
        timeZone: 'Asia/Manila',
    });

const dayText = (day: string, withYear = true) =>
    new Date(`${day}T00:00`).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: withYear ? 'numeric' : undefined,
    });

/** "Dec 1 to Dec 15, 2026", also with only one of the two. */
export const rangeText = ({
    from,
    to,
}: {
    from: string | null;
    to: string | null;
}) =>
    from === to && from
        ? dayText(from)
        : from && to
          ? `${dayText(from, from.slice(0, 4) !== to.slice(0, 4))} to ${dayText(to)}`
          : from
            ? `Since ${dayText(from)}`
            : to
              ? `Until ${dayText(to)}`
              : 'Any day';

/** Asks for the first and last day of what a page shows. Render it only while it is open. */
export function DatesDialog({
    from,
    to,
    today,
    confirm,
    onConfirm,
    onClose,
}: {
    from: string;
    to: string;
    today: string;
    confirm: string;
    onConfirm: (from: string, to: string) => void;
    onClose: () => void;
}) {
    const [first, setFirst] = useState(from);
    const [last, setLast] = useState(to);

    return (
        <FormDialog
            onOpenChange={(open) => !open && onClose()}
            title="Choose the dates"
            confirm={confirm}
            back="Cancel"
            processing={false}
            onSubmit={() => onConfirm(first, last)}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="dates-from" label="From">
                    <input
                        id="dates-from"
                        type="date"
                        required
                        max={last || today}
                        value={first}
                        onChange={(event) => setFirst(event.target.value)}
                        className={inputClass}
                    />
                </Field>
                <Field id="dates-until" label="Until">
                    <input
                        id="dates-until"
                        type="date"
                        required
                        min={first}
                        max={today}
                        value={last}
                        onChange={(event) => setLast(event.target.value)}
                        className={inputClass}
                    />
                </Field>
            </div>
        </FormDialog>
    );
}
