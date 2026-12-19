import { useForm } from '@inertiajs/react';
import { TriangleAlert, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { VisitTimeFields } from '@/components/staff/visit-time-fields';
import {
    Field,
    FieldError,
    inputClass,
    labelClass,
    StaffButton,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { assign, cancel, update } from '@/routes/marketing/visits';
import type {
    BusyBlock,
    Option,
    SelectedVisit,
    VisitPerson,
} from '@/types/marketing';

/** The id of the form, so the button at the bottom of a phone can send it. */
export const ASSIGN_FORM = 'assign-visit';

/** One sales person's day, with this visit drawn over it. */
function DayBar({ busy, visit }: { busy: BusyBlock[]; visit: BusyBlock }) {
    const place = (block: BusyBlock) => ({
        left: `${block.left}%`,
        width: `${block.width}%`,
    });

    return (
        <div aria-hidden={true} className="mt-1.5">
            <div className="relative h-[22px] overflow-hidden rounded bg-neutral-100">
                {busy.map((block) => (
                    <span
                        key={block.left}
                        className="absolute inset-y-0 bg-neutral-600"
                        style={place(block)}
                    />
                ))}
                <span
                    className="absolute inset-y-0 border-2 border-sky-700"
                    style={place(visit)}
                />
            </div>
            <div className="mt-1 grid grid-cols-4 text-xs text-quiet">
                {['10 AM', '12 PM', '2 PM', '4 PM'].map((hour) => (
                    <span key={hour}>{hour}</span>
                ))}
            </div>
        </div>
    );
}

function Person({
    person,
    visit,
    checked,
    onPick,
}: {
    person: VisitPerson;
    visit: BusyBlock;
    checked: boolean;
    onPick: () => void;
}) {
    const clash = !person.free && !person.declined;

    return (
        <label
            className={cn(
                'flex gap-3 border-t border-dashed border-neutral-300 py-3.5 first:border-0 first:pt-0',
                person.declined ? 'text-quiet' : 'cursor-pointer',
            )}
        >
            <input
                type="radio"
                name="sales_id"
                value={person.id}
                checked={checked}
                disabled={person.declined}
                onChange={onPick}
                className="size-[22px] shrink-0 accent-neutral-900"
            />
            <span className="min-w-0 flex-1">
                <span className="block font-semibold">{person.name}</span>
                <span
                    className={cn(
                        'flex gap-1.5 text-[13px]/[1.4]',
                        clash ? 'text-amber-800' : 'text-quiet',
                    )}
                >
                    {clash && (
                        <TriangleAlert
                            aria-hidden={true}
                            className="mt-0.5 size-3.5 shrink-0"
                        />
                    )}
                    {person.note}
                </span>
                {!person.declined && (
                    <DayBar busy={person.busy} visit={visit} />
                )}
            </span>
        </label>
    );
}

/** The sales person picked for a visit, shared with the phone's bottom bar. */
export function useAssign(visit: SelectedVisit | null) {
    const form = useForm({
        sales_id:
            visit?.sales_id ??
            visit?.people.find((person) => person.free)?.id ??
            null,
    });
    const person = visit?.people.find(
        (one) => one.id === form.data.sales_id && !one.declined,
    );
    const asked = Boolean(person && person.id === visit?.sales_id);

    return {
        form,
        label: person
            ? asked
                ? `${person.name} is asked`
                : `Assign ${person.name}`
            : 'Pick a sales person',
        ready: Boolean(person) && !asked && !form.processing,
    };
}

/** Where Marketing picks who takes a visit, and moves or cancels it. */
export function VisitPanel({
    visit,
    assigning,
    times,
    today,
    className,
}: {
    visit: SelectedVisit;
    assigning: ReturnType<typeof useAssign>;
    times: Option[];
    today: string;
    className?: string;
}) {
    const { form, label, ready } = assigning;
    const [who, ...why] = (visit.declined ?? '').split('. ');

    return (
        <section
            aria-labelledby="visit-title"
            className={cn(
                'rounded-md border-2 border-neutral-900 p-4 lg:p-6',
                className,
            )}
        >
            <h2
                id="visit-title"
                className="text-xl font-semibold tracking-[-0.02em]"
            >
                {visit.client}
            </h2>
            <p className="mt-1">
                {visit.title}
                {visit.soon && `, ${visit.soon}`}
            </p>
            {visit.notes && (
                <p className="mt-2 whitespace-pre-line text-quiet">
                    {visit.notes}
                </p>
            )}
            {visit.declined && (
                <p className="mt-4 flex items-center gap-3.5 rounded-md border border-rose-200 bg-rose-50 px-4 py-3.5 text-rose-700">
                    <Undo2
                        aria-hidden={true}
                        className="size-[18px] shrink-0"
                    />
                    <span>
                        <strong>{who}.</strong> {why.join('. ')}
                    </span>
                </p>
            )}

            <form
                id={ASSIGN_FORM}
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(assign(visit.id), { preserveScroll: true });
                }}
                className="mt-4"
            >
                <fieldset>
                    <legend className="sr-only">Sales person</legend>
                    <div
                        aria-hidden={true}
                        className="mb-3.5 flex items-center justify-between gap-3"
                    >
                        <span className={labelClass}>Sales person</span>
                        <span className="flex gap-4 text-[13px]">
                            <span className="flex items-center gap-1.5">
                                <span className="size-3.5 rounded-xs bg-neutral-600" />
                                Busy
                            </span>
                            <span className="flex items-center gap-1.5">
                                <span className="size-3.5 border-2 border-sky-700" />
                                This visit
                            </span>
                        </span>
                    </div>
                    {visit.people.length === 0 && (
                        <p className="text-quiet">
                            There is no sales person yet.
                        </p>
                    )}
                    <div>
                        {visit.people.map((person) => (
                            <Person
                                key={person.id}
                                person={person}
                                visit={visit.block}
                                checked={form.data.sales_id === person.id}
                                onPick={() =>
                                    form.setData('sales_id', person.id)
                                }
                            />
                        ))}
                    </div>
                </fieldset>
                <FieldError message={form.errors.sales_id} />
                <StaffButton
                    type="submit"
                    disabled={!ready}
                    className="mt-2 hidden w-full lg:inline-flex"
                >
                    {label}
                </StaffButton>
            </form>

            <ChangeVisit visit={visit} times={times} today={today} />
        </section>
    );
}

function ChangeVisit({
    visit,
    times,
    today,
}: {
    visit: SelectedVisit;
    times: Option[];
    today: string;
}) {
    const [moving, setMoving] = useState(false);
    const form = useForm({
        reason: '',
        date: visit.date,
        time: visit.starts,
    });

    return (
        <details className="mt-3 rounded-md border border-neutral-300 lg:mt-4">
            <summary className="flex min-h-11 cursor-pointer list-none items-center justify-center rounded-md px-4 text-sm font-bold tracking-[0.08em] uppercase outline-none hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-950 [&::-webkit-details-marker]:hidden">
                Change or cancel
            </summary>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(update(visit.id), { preserveScroll: true });
                }}
                className="flex flex-col gap-3 border-t border-neutral-200 p-4 pt-3.5"
            >
                <Field
                    id="change-reason"
                    label="Reason, the client will see it"
                    error={form.errors.reason}
                >
                    <textarea
                        id="change-reason"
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
                {moving && (
                    <VisitTimeFields
                        date={form.data.date}
                        time={form.data.time}
                        times={times}
                        today={today}
                        errors={form.errors}
                        onChange={(changes) =>
                            form.setData((data) => ({ ...data, ...changes }))
                        }
                    />
                )}
                <div className="flex flex-wrap gap-2">
                    {moving ? (
                        <StaffButton
                            key="save"
                            type="submit"
                            disabled={form.processing}
                            className="flex-1 basis-[150px]"
                        >
                            Move the visit
                        </StaffButton>
                    ) : (
                        <StaffButton
                            key="move"
                            variant="outline"
                            className="flex-1 basis-[150px]"
                            onClick={() => setMoving(true)}
                        >
                            Pick a new date
                        </StaffButton>
                    )}
                    {moving ? (
                        <StaffButton
                            key="keep"
                            variant="outline"
                            className="flex-1 basis-[130px]"
                            onClick={() => setMoving(false)}
                        >
                            Keep the date
                        </StaffButton>
                    ) : (
                        <StaffButton
                            key="cancel"
                            variant="danger"
                            className="flex-1 basis-[130px]"
                            disabled={form.processing}
                            onClick={(event) => {
                                if (
                                    event.currentTarget.form?.reportValidity()
                                ) {
                                    form.submit(cancel(visit.id), {
                                        preserveScroll: true,
                                    });
                                }
                            }}
                        >
                            Cancel visit
                        </StaffButton>
                    )}
                </div>
            </form>
        </details>
    );
}
