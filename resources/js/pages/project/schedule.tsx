import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { MapPin, Plus, TriangleAlert, Truck, X } from 'lucide-react';
import { Fragment, useEffect, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { ReasonDialog } from '@/components/staff/reason-dialog';
import { Select } from '@/components/staff/select';
import {
    ActionBar,
    Badge,
    captionClass,
    Field,
    FieldError,
    inputClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import {
    addDays,
    clashDays,
    daysBetween,
    isDay,
    isSunday,
    longDay,
    range,
    shortDay,
    toDate,
    workingDays,
} from '@/lib/working-days';
import {
    projects as projectsPage,
    schedule as schedulePage,
} from '@/routes/project';
import { change } from '@/routes/project/installers';
import { store } from '@/routes/project/schedule';
import type {
    ScheduleData,
    ScheduleForm,
    ScheduleInstaller,
} from '@/types/project';

type Props = {
    schedule: ScheduleData;
    progress_url: string;
    inquiry_url: string;
};

/** The longest stretch the chart draws. */
const CHART_DAYS = 84;

type Clash = {
    assignment: number;
    installer: string;
    reference: string;
    days: string;
    from: string;
    to: string;
};

/** One schedule for the whole inquiry: the delivery, each project and its installers. */
export default function SchedulePage({
    schedule,
    progress_url,
    inquiry_url,
}: Props) {
    const { reference } = schedule;
    const form = useForm<ScheduleForm>(schedule.form);
    const errors = form.errors as Record<string, string | undefined>;
    const canChange = schedule.locked === null;
    const calendar = useMemo(
        () =>
            workingDays(
                schedule.holidays.map((day) => day.date),
                schedule.max_days,
            ),
        [schedule.holidays, schedule.max_days],
    );
    const holidayName = useMemo(
        () => new Map(schedule.holidays.map((day) => [day.date, day.name])),
        [schedule.holidays],
    );
    const installers = useMemo(
        () =>
            new Map(
                schedule.projects.flatMap((project) =>
                    project.installers.map(
                        (one) => [one.id, { ...one, project }] as const,
                    ),
                ),
            ),
        [schedule.projects],
    );

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Projects', href: projectsPage() },
                { title: reference, href: schedulePage(reference) },
            ],
        });
    }, [reference]);

    // The dates as they would be, worked out the way the server does.
    const plan = useMemo(() => {
        const projects = new Map(
            form.data.projects.map((row) => {
                const days = Number(row.days);
                const valid =
                    isDay(row.starts_on) &&
                    days >= 1 &&
                    calendar.isWorking(row.starts_on, row.extra);

                return [
                    row.id,
                    valid
                        ? {
                              start: row.starts_on,
                              end: calendar.end(row.starts_on, days, row.extra),
                              days,
                              extra: row.extra,
                          }
                        : null,
                ] as const;
            }),
        );
        const people = new Map(
            form.data.installers.map((row) => {
                const one = installers.get(row.id);
                const project = one ? projects.get(one.project.id) : null;
                const days = Number(row.days);

                return [
                    row.id,
                    project && isDay(row.starts_on) && days >= 1
                        ? {
                              start: row.starts_on,
                              end: calendar.end(
                                  row.starts_on,
                                  days,
                                  project.extra,
                              ),
                              days,
                          }
                        : null,
                ] as const;
            }),
        );
        const clashes: Clash[] = [];

        people.forEach((dates, id) => {
            const one = installers.get(id);

            for (const booking of schedule.bookings) {
                if (
                    !dates ||
                    !one ||
                    booking.installer_id !== one.installer_id
                ) {
                    continue;
                }

                const from =
                    dates.start > booking.from ? dates.start : booking.from;
                const to = dates.end < booking.to ? dates.end : booking.to;

                if (from <= to) {
                    clashes.push({
                        assignment: id,
                        installer: one.name,
                        reference: booking.reference,
                        days: clashDays(from, to),
                        from,
                        to,
                    });
                }
            }
        });

        const ends = [...projects.values()]
            .map((dates) => dates?.end)
            .filter((day): day is string => !!day)
            .sort();

        return {
            projects,
            people,
            clashes,
            done: ends.at(-1) ?? null,
        };
    }, [form.data, calendar, installers, schedule.bookings]);

    const changed =
        JSON.stringify({
            ...form.data,
            installers: [],
            reason: '',
        }) !== JSON.stringify({ ...schedule.form, installers: [], reason: '' });
    const sends = schedule.must_send || changed;
    // Nothing to save yet.
    const idle =
        !sends && JSON.stringify(form.data) === JSON.stringify(schedule.form);
    const spare =
        plan.done && schedule.target_date
            ? daysBetween(plan.done, schedule.target_date)
            : null;
    const blocked = !canChange || plan.clashes.length > 0;

    const submit = () =>
        form.post(store(reference).url, { preserveScroll: true });

    const sendButton = (size: 'base' | 'bar') => (
        <StaffButton
            type="button"
            size={size}
            disabled={blocked || idle || form.processing}
            onClick={submit}
            className="w-full"
        >
            {sends ? 'Send to client for approval' : 'Save installer dates'}
        </StaffButton>
    );

    return (
        <>
            <Head title={`Schedule, ${reference}`} />
            <PageHead
                title={schedule.title}
                badge={<Badge {...schedule.status} />}
                plain
                action={
                    <span className="flex gap-2">
                        <Link
                            href={inquiry_url}
                            className={staffButton({ variant: 'outline' })}
                        >
                            Open inquiry
                        </Link>
                        <Link
                            href={progress_url}
                            className={staffButton({ variant: 'outline' })}
                        >
                            Progress
                        </Link>
                    </span>
                }
            >
                {reference}, for {schedule.client}. One schedule for the whole
                inquiry, approved by the client.
            </PageHead>
            <span className="mt-2 flex gap-4 lg:hidden">
                <Link
                    href={inquiry_url}
                    className="text-sm font-semibold underline underline-offset-4"
                >
                    Open inquiry
                </Link>
                <Link
                    href={progress_url}
                    className="text-sm font-semibold underline underline-offset-4"
                >
                    Progress
                </Link>
            </span>

            <div className="mt-4 flex flex-col gap-3 lg:mt-0 lg:mb-6">
                {schedule.locked && <Warning>{schedule.locked}</Warning>}
                {schedule.outstanding.length > 0 && (
                    <Warning>
                        Not everything is released yet:{' '}
                        {schedule.outstanding.join(', ')}. Set the delivery
                        after it arrives.
                    </Warning>
                )}
                {plan.clashes.map((clash) => (
                    <ClashBanner
                        key={`${clash.assignment}-${clash.reference}-${clash.from}`}
                        clash={clash}
                        reference={reference}
                        one={installers.get(clash.assignment)}
                        canChange={canChange}
                    />
                ))}
                <p
                    className={cn(
                        'flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded-md border px-4 py-3.5 text-sm lg:px-5',
                        schedule.state.tone === 'rose'
                            ? 'border-rose-200 bg-rose-50'
                            : 'border-neutral-200',
                    )}
                >
                    <Badge
                        label={schedule.state.label}
                        tone={schedule.state.tone}
                    />
                    <span>{schedule.state.text}</span>
                </p>
            </div>

            <Chart
                schedule={schedule}
                plan={plan}
                delivery={form.data.delivery_date}
                hours={form.data.delivery_hours}
                calendar={calendar}
                holidayName={holidayName}
            />

            <div className="mt-6 grid gap-6 pb-28 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start lg:pb-0">
                <div className="flex min-w-0 flex-col gap-6">
                    <Panel title="Dates" boxed>
                        <fieldset
                            disabled={!canChange}
                            className="flex flex-col divide-y divide-neutral-200 px-5"
                        >
                            <legend className="sr-only">Dates</legend>
                            <div className="grid gap-4 py-5 sm:grid-cols-3">
                                <Field
                                    id="delivery_date"
                                    label={
                                        schedule.pickup
                                            ? 'Pickup date'
                                            : 'Delivery date'
                                    }
                                    error={errors.delivery_date}
                                >
                                    <input
                                        id="delivery_date"
                                        type="date"
                                        min={schedule.today}
                                        value={form.data.delivery_date}
                                        onChange={(event) =>
                                            form.setData(
                                                'delivery_date',
                                                event.target.value,
                                            )
                                        }
                                        className={inputClass}
                                    />
                                </Field>
                                <Field
                                    id="delivery_time"
                                    label={
                                        schedule.pickup
                                            ? 'Pickup time'
                                            : 'Delivery time'
                                    }
                                    error={errors.delivery_time}
                                >
                                    <Select
                                        id="delivery_time"
                                        value={form.data.delivery_time}
                                        onChange={(event) =>
                                            form.setData(
                                                'delivery_time',
                                                event.target.value,
                                            )
                                        }
                                    >
                                        {schedule.times.map((time) => (
                                            <option
                                                key={time.value}
                                                value={time.value}
                                            >
                                                {time.label}
                                            </option>
                                        ))}
                                    </Select>
                                </Field>
                                <Field
                                    id="delivery_hours"
                                    label="Hours"
                                    error={errors.delivery_hours}
                                >
                                    <input
                                        id="delivery_hours"
                                        type="number"
                                        min={1}
                                        max={schedule.max_hours}
                                        value={form.data.delivery_hours}
                                        onChange={(event) =>
                                            form.setData(
                                                'delivery_hours',
                                                event.target.value,
                                            )
                                        }
                                        className={inputClass}
                                    />
                                </Field>
                            </div>

                            {form.data.projects.map((row, index) => {
                                const project = schedule.projects.find(
                                    (one) => one.id === row.id,
                                );
                                const dates = plan.projects.get(row.id);

                                if (!project) {
                                    return null;
                                }

                                return (
                                    <ProjectDates
                                        key={row.id}
                                        name={project.name}
                                        index={index}
                                        row={row}
                                        ends={dates?.end ?? null}
                                        errors={errors}
                                        today={schedule.today}
                                        maxDays={schedule.max_days}
                                        isClosed={(day) =>
                                            isSunday(day) ||
                                            calendar.isHoliday(day)
                                        }
                                        onChange={(next) =>
                                            form.setData(
                                                'projects',
                                                form.data.projects.map(
                                                    (one, at) =>
                                                        at === index
                                                            ? {
                                                                  ...one,
                                                                  ...next,
                                                              }
                                                            : one,
                                                ),
                                            )
                                        }
                                    >
                                        {project.installers.map((one) => {
                                            const at =
                                                form.data.installers.findIndex(
                                                    (person) =>
                                                        person.id === one.id,
                                                );
                                            const person =
                                                form.data.installers[at];
                                            const span = plan.people.get(
                                                one.id,
                                            );

                                            if (!person) {
                                                return null;
                                            }

                                            return (
                                                <InstallerDates
                                                    key={one.id}
                                                    one={one}
                                                    index={at}
                                                    starts={person.starts_on}
                                                    days={person.days}
                                                    ends={span?.end ?? null}
                                                    min={dates?.start}
                                                    max={dates?.end}
                                                    errors={errors}
                                                    maxDays={schedule.max_days}
                                                    onChange={(next) =>
                                                        form.setData(
                                                            'installers',
                                                            form.data.installers.map(
                                                                (item, i) =>
                                                                    i === at
                                                                        ? {
                                                                              ...item,
                                                                              ...next,
                                                                          }
                                                                        : item,
                                                            ),
                                                        )
                                                    }
                                                />
                                            );
                                        })}
                                    </ProjectDates>
                                );
                            })}

                            {schedule.needs_reason && changed && (
                                <div className="py-5">
                                    <Field
                                        id="reason"
                                        label="Why the dates change"
                                        error={errors.reason}
                                        hint="The client sees this, and approves the new dates. The approved ones stay in force until then."
                                    >
                                        <textarea
                                            id="reason"
                                            rows={3}
                                            maxLength={500}
                                            value={form.data.reason}
                                            onChange={(event) =>
                                                form.setData(
                                                    'reason',
                                                    event.target.value,
                                                )
                                            }
                                            className={inputClass}
                                        />
                                    </Field>
                                </div>
                            )}
                        </fieldset>
                    </Panel>

                    {schedule.versions.length > 0 && (
                        <Panel title="Versions sent" boxed>
                            <ol className="divide-y divide-neutral-200">
                                {schedule.versions.map((version) => (
                                    <li
                                        key={version.name}
                                        className="flex flex-col gap-1 px-5 py-4 text-sm"
                                    >
                                        <span className="flex flex-wrap items-center gap-2">
                                            <span className="font-semibold">
                                                {version.name}
                                            </span>
                                            {version.in_force && (
                                                <Badge
                                                    label="In force"
                                                    tone="green"
                                                />
                                            )}
                                            {version.answer ? (
                                                <Badge
                                                    label={version.answer.label}
                                                    tone={version.answer.tone}
                                                />
                                            ) : (
                                                <Badge
                                                    label="No answer"
                                                    tone="slate"
                                                />
                                            )}
                                        </span>
                                        <span className="text-quiet">
                                            Sent {version.sent} by {version.by}.
                                            Delivery {version.delivery}
                                            {version.done &&
                                                `. Done by ${version.done}`}
                                            .
                                        </span>
                                        {version.reason && (
                                            <span>Why: {version.reason}</span>
                                        )}
                                        {version.answer && (
                                            <span className="text-quiet">
                                                {version.answer.label}{' '}
                                                {version.answer.when}
                                                {version.answer.reason &&
                                                    `: ${version.answer.reason}`}
                                                {version.answer.by &&
                                                    `. ${version.answer.by}`}
                                                .
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </ol>
                        </Panel>
                    )}
                </div>

                <div className="flex flex-col gap-6">
                    <section
                        aria-labelledby="done"
                        className="flex flex-col gap-4 rounded-md border border-neutral-900 p-5 ring-1 ring-neutral-900"
                    >
                        <h2
                            id="done"
                            className="text-xl font-semibold tracking-[-0.02em]"
                        >
                            {plan.done
                                ? `Done by ${longDay(plan.done)}`
                                : 'Set the dates'}
                        </h2>
                        <dl className="divide-y divide-neutral-200 text-sm">
                            <Summary
                                label="Client target"
                                value={
                                    schedule.target_date
                                        ? toDate(
                                              schedule.target_date,
                                          ).toLocaleDateString('en-US', {
                                              timeZone: 'UTC',
                                              month: 'short',
                                              day: 'numeric',
                                              year: 'numeric',
                                          })
                                        : 'None given'
                                }
                            />
                            {spare !== null && (
                                <Summary
                                    label={
                                        spare >= 0 ? 'Time to spare' : 'Late by'
                                    }
                                    value={`${Math.abs(spare)} ${Math.abs(spare) === 1 ? 'day' : 'days'}`}
                                    danger={spare < 0}
                                />
                            )}
                            <Summary
                                label="Conflicts"
                                value={
                                    plan.clashes.length === 0
                                        ? 'None'
                                        : `${new Set(plan.clashes.map((clash) => clash.assignment)).size} ${plan.clashes.length === 1 ? 'installer' : 'installers'}`
                                }
                                danger={plan.clashes.length > 0}
                            />
                        </dl>
                        <span className="hidden lg:block">
                            {sendButton('base')}
                        </span>
                        <p className="text-[13px] text-quiet">
                            {plan.clashes.length > 0
                                ? 'Fix the conflict first. '
                                : ''}
                            {sends
                                ? 'Work starts only after the client approves these dates.'
                                : idle
                                  ? 'Nothing changed. A new date goes back to the client for approval.'
                                  : 'Only installer dates changed, so the client is not asked again.'}
                        </p>
                    </section>

                    <Panel title="Site" boxed>
                        <dl className="flex flex-col gap-3 px-5 py-4 text-sm">
                            <div className="flex justify-between gap-4">
                                <dt className="text-quiet">Address</dt>
                                <dd className="text-right font-semibold">
                                    {schedule.site.address ?? 'No address'}
                                </dd>
                            </div>
                            {schedule.site.contact && (
                                <div className="flex justify-between gap-4">
                                    <dt className="text-quiet">Contact</dt>
                                    <dd className="text-right font-semibold">
                                        {schedule.site.contact}
                                    </dd>
                                </div>
                            )}
                            {schedule.site.map && (
                                <a
                                    href={schedule.site.map}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="flex items-center gap-2 font-semibold underline underline-offset-4"
                                >
                                    <MapPin
                                        aria-hidden={true}
                                        className="size-4"
                                    />
                                    {schedule.site.pinned
                                        ? 'Open the pin on a map'
                                        : 'Find the address on a map'}
                                </a>
                            )}
                        </dl>
                    </Panel>
                </div>
            </div>

            <ActionBar>{sendButton('bar')}</ActionBar>
        </>
    );
}

function Warning({ children }: { children: ReactNode }) {
    return (
        <p className="flex items-start gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3.5 text-sm text-amber-900 lg:px-5">
            <TriangleAlert
                aria-hidden={true}
                className="mt-0.5 size-5 shrink-0"
            />
            <span>{children}</span>
        </p>
    );
}

function Summary({
    label,
    value,
    danger = false,
}: {
    label: string;
    value: string;
    danger?: boolean;
}) {
    return (
        <div className="flex justify-between gap-4 py-2.5">
            <dt className="text-quiet">{label}</dt>
            <dd className={cn('font-semibold', danger && 'text-rose-700')}>
                {value}
            </dd>
        </div>
    );
}

/** An installer booked elsewhere on the same days, and the way to ask for someone else. */
function ClashBanner({
    clash,
    reference,
    one,
    canChange,
}: {
    clash: Clash;
    reference: string;
    one: (ScheduleInstaller & { project: { name: string } }) | undefined;
    canChange: boolean;
}) {
    return (
        <div className="flex flex-col gap-3 rounded-md border border-rose-200 bg-rose-50 px-4 py-3.5 text-sm text-rose-900 sm:flex-row sm:items-center sm:justify-between lg:px-5">
            <p className="flex items-start gap-3">
                <TriangleAlert
                    aria-hidden={true}
                    className="mt-0.5 size-5 shrink-0"
                />
                <span>
                    <strong>
                        {clash.installer} is already booked on {clash.days}
                    </strong>{' '}
                    for {clash.reference}. Ask for another installer, or move
                    the dates.
                </span>
            </p>
            {one?.change_asked ? (
                <span className="shrink-0 font-semibold">
                    Asked for another installer
                </span>
            ) : (
                canChange &&
                one && (
                    <ReasonDialog
                        trigger={
                            <StaffButton type="button" className="shrink-0">
                                Ask for another installer
                            </StaffButton>
                        }
                        title={`Ask to reassign ${one.name}`}
                        description={`The Installation Coordinator puts someone else on ${one.project.name}.`}
                        label="Why"
                        confirm="Send the request"
                        action={change({
                            inquiry: reference,
                            assignment: one.id,
                        })}
                        details={`${one.name} is booked on ${clash.days} for ${clash.reference}.`}
                    />
                )
            )}
        </div>
    );
}

function ProjectDates({
    name,
    index,
    row,
    ends,
    errors,
    today,
    maxDays,
    isClosed,
    onChange,
    children,
}: {
    name: string;
    index: number;
    row: ScheduleForm['projects'][number];
    ends: string | null;
    errors: Record<string, string | undefined>;
    today: string;
    maxDays: number;
    isClosed: (day: string) => boolean;
    onChange: (next: Partial<ScheduleForm['projects'][number]>) => void;
    children: ReactNode;
}) {
    const [adding, setAdding] = useState(false);
    const [extra, setExtra] = useState('');
    const key = `projects.${index}`;
    const problem =
        extra === ''
            ? null
            : !isClosed(extra)
              ? 'Add only a Sunday or a holiday.'
              : row.extra.includes(extra)
                ? 'Already added.'
                : null;

    return (
        <div className="flex flex-col gap-4 py-5">
            <div className="grid gap-4 sm:grid-cols-3">
                <Field
                    id={`${key}.starts_on`}
                    label={`${name} starts`}
                    error={errors[`${key}.starts_on`]}
                >
                    <input
                        id={`${key}.starts_on`}
                        type="date"
                        min={today}
                        value={row.starts_on}
                        onChange={(event) =>
                            onChange({ starts_on: event.target.value })
                        }
                        className={inputClass}
                    />
                </Field>
                <Field
                    id={`${key}.days`}
                    label="Working days"
                    error={errors[`${key}.days`]}
                >
                    <input
                        id={`${key}.days`}
                        type="number"
                        min={1}
                        max={maxDays}
                        value={row.days}
                        onChange={(event) =>
                            onChange({ days: event.target.value })
                        }
                        className={inputClass}
                    />
                </Field>
                <div className="flex flex-col gap-1.5">
                    <p className={captionClass}>Finishes</p>
                    <p className="flex min-h-11 items-center font-semibold">
                        {ends ? longDay(ends) : '—'}
                    </p>
                </div>
            </div>

            {(row.extra.length > 0 || adding) && (
                <div className="flex flex-col gap-2">
                    <p className={captionClass}>Sundays and holidays worked</p>
                    <ul className="flex flex-wrap gap-2">
                        {row.extra.map((day) => (
                            <li
                                key={day}
                                className="flex items-center gap-1 rounded-md border border-neutral-300 py-1 pr-1 pl-2.5 text-sm"
                            >
                                {longDay(day)}
                                <button
                                    type="button"
                                    aria-label={`Take off ${longDay(day)}`}
                                    onClick={() =>
                                        onChange({
                                            extra: row.extra.filter(
                                                (one) => one !== day,
                                            ),
                                        })
                                    }
                                    className="grid size-7 place-items-center"
                                >
                                    <X aria-hidden={true} className="size-4" />
                                </button>
                            </li>
                        ))}
                    </ul>
                    <FieldError message={errors[`${key}.extra`]} />
                </div>
            )}

            {adding ? (
                <div className="flex flex-col gap-2 sm:flex-row sm:items-end">
                    <Field
                        id={`${key}.extra-day`}
                        label="Sunday or holiday"
                        error={problem ?? undefined}
                        className="sm:w-56"
                    >
                        <input
                            id={`${key}.extra-day`}
                            type="date"
                            min={row.starts_on || today}
                            value={extra}
                            onChange={(event) => setExtra(event.target.value)}
                            className={inputClass}
                        />
                    </Field>
                    <span className="flex gap-2">
                        <StaffButton
                            type="button"
                            disabled={extra === '' || problem !== null}
                            onClick={() => {
                                onChange({
                                    extra: [...row.extra, extra].sort(),
                                });
                                setExtra('');
                                setAdding(false);
                            }}
                        >
                            Add
                        </StaffButton>
                        <StaffButton
                            type="button"
                            variant="outline"
                            onClick={() => {
                                setExtra('');
                                setAdding(false);
                            }}
                        >
                            Cancel
                        </StaffButton>
                    </span>
                </div>
            ) : (
                <StaffButton
                    type="button"
                    variant="outline"
                    onClick={() => setAdding(true)}
                    className="self-start"
                >
                    <Plus aria-hidden={true} className="size-4" />
                    Add a Sunday or holiday
                </StaffButton>
            )}

            {children}
        </div>
    );
}

function InstallerDates({
    one,
    index,
    starts,
    days,
    ends,
    min,
    max,
    errors,
    maxDays,
    onChange,
}: {
    one: ScheduleInstaller;
    index: number;
    starts: string;
    days: string;
    ends: string | null;
    min: string | undefined;
    max: string | undefined;
    errors: Record<string, string | undefined>;
    maxDays: number;
    onChange: (next: { starts_on?: string; days?: string }) => void;
}) {
    const key = `installers.${index}`;
    const outside = ends && min && max && (starts < min || ends > max);

    return (
        <div className="grid gap-4 rounded-md bg-neutral-50 p-4 sm:grid-cols-3">
            <Field
                id={`${key}.starts_on`}
                label={`${one.name}${one.lead ? ', lead' : ''}`}
                error={
                    errors[`${key}.starts_on`] ??
                    (outside
                        ? 'Keep them within the project’s dates.'
                        : undefined)
                }
            >
                <input
                    id={`${key}.starts_on`}
                    type="date"
                    min={min}
                    max={max}
                    value={starts}
                    onChange={(event) =>
                        onChange({ starts_on: event.target.value })
                    }
                    className={inputClass}
                />
            </Field>
            <Field
                id={`${key}.days`}
                label="Working days"
                error={errors[`${key}.days`]}
            >
                <input
                    id={`${key}.days`}
                    type="number"
                    min={1}
                    max={maxDays}
                    value={days}
                    onChange={(event) => onChange({ days: event.target.value })}
                    className={inputClass}
                />
            </Field>
            <div className="flex flex-col gap-1.5">
                <p className={captionClass}>Finishes</p>
                <p className="flex min-h-11 items-center font-semibold">
                    {ends ? longDay(ends) : '—'}
                </p>
            </div>
        </div>
    );
}

/** The delivery, each project and its installers as bars over the days. */
function Chart({
    schedule,
    plan,
    delivery,
    hours,
    calendar,
    holidayName,
}: {
    schedule: ScheduleData;
    plan: {
        projects: Map<
            number,
            { start: string; end: string; days: number } | null
        >;
        people: Map<
            number,
            { start: string; end: string; days: number } | null
        >;
        clashes: Clash[];
    };
    delivery: string;
    hours: string;
    calendar: ReturnType<typeof workingDays>;
    holidayName: Map<string, string>;
}) {
    const starts = [
        ...(isDay(delivery) ? [delivery] : []),
        ...[...plan.projects.values()].map((dates) => dates?.start),
    ].filter((day): day is string => !!day);
    const ends = [
        ...(isDay(delivery) ? [delivery] : []),
        ...[...plan.projects.values()].map((dates) => dates?.end),
    ].filter((day): day is string => !!day);

    if (starts.length === 0) {
        return null;
    }

    const first = [...starts].sort()[0];
    // From the Monday of its week to the Sunday of the last week.
    const from = addDays(first, -((toDate(first).getUTCDay() + 6) % 7));
    const lastEnd = [...ends].sort().at(-1) ?? first;
    const to = addDays(lastEnd, (7 - toDate(lastEnd).getUTCDay()) % 7);
    const count = Math.min(daysBetween(from, to) + 1, CHART_DAYS);
    const days = Array.from({ length: count }, (_, index) =>
        addDays(from, index),
    );
    const position = (start: string, end: string) => {
        const left = Math.max(0, daysBetween(from, start));
        const right = Math.min(count - 1, daysBetween(from, end));

        return right < left
            ? null
            : {
                  left: `${(left / count) * 100}%`,
                  width: `${((right - left + 1) / count) * 100}%`,
              };
    };
    const columns = `minmax(150px, 200px) repeat(${count}, minmax(30px, 1fr))`;
    const clashOf = (id: number) =>
        plan.clashes.find((clash) => clash.assignment === id);

    return (
        <section
            aria-labelledby="chart"
            className="rounded-md border border-neutral-200"
        >
            <h2
                id="chart"
                className="border-b border-neutral-200 px-5 py-4 font-semibold"
            >
                {range(days[0], days[count - 1])}
            </h2>
            <div className="overflow-x-auto">
                <div
                    className="grid min-w-[760px]"
                    style={{ gridTemplateColumns: columns }}
                >
                    <div className="flex items-end border-b border-neutral-200 px-5 py-3 text-xs font-bold tracking-[0.05em] uppercase">
                        {toDate(days[0]).toLocaleDateString('en-US', {
                            timeZone: 'UTC',
                            month: 'long',
                            year: 'numeric',
                        })}
                    </div>
                    {days.map((day) => (
                        <div
                            key={day}
                            title={holidayName.get(day)}
                            className={cn(
                                'border-b border-neutral-200 py-3 text-center text-[11px] leading-tight font-semibold',
                                !calendar.isWorking(day) &&
                                    'bg-neutral-100 text-quiet',
                            )}
                        >
                            <span className="block">
                                {toDate(day).toLocaleDateString('en-US', {
                                    timeZone: 'UTC',
                                    weekday: 'narrow',
                                })}
                            </span>
                            <span className="block">
                                {toDate(day).getUTCDate()}
                            </span>
                        </div>
                    ))}

                    {isDay(delivery) && (
                        <>
                            <RowLabel
                                title={schedule.pickup ? 'Pickup' : 'Delivery'}
                                detail={`${longDay(delivery)}, ${hours} ${Number(hours) === 1 ? 'hour' : 'hours'}`}
                            />
                            <Track days={days} calendar={calendar}>
                                {position(delivery, delivery) && (
                                    <span
                                        className="absolute top-1/2 grid h-8 -translate-y-1/2 place-items-center rounded-md bg-sky-700 text-white"
                                        style={
                                            position(delivery, delivery) ?? {}
                                        }
                                    >
                                        <Truck
                                            aria-label={
                                                schedule.pickup
                                                    ? 'Pickup'
                                                    : 'Delivery'
                                            }
                                            className="size-4"
                                        />
                                    </span>
                                )}
                            </Track>
                        </>
                    )}

                    {schedule.projects.map((project) => {
                        const dates = plan.projects.get(project.id);
                        const bar = dates
                            ? position(dates.start, dates.end)
                            : null;

                        return (
                            <Fragment key={project.id}>
                                <RowLabel
                                    title={project.name}
                                    detail={
                                        dates
                                            ? `${dates.days} working ${dates.days === 1 ? 'day' : 'days'}`
                                            : 'No dates yet'
                                    }
                                    top
                                />
                                <Track days={days} calendar={calendar}>
                                    {dates && bar && (
                                        <span
                                            className="absolute top-1/2 flex h-8 -translate-y-1/2 items-center truncate rounded-md bg-neutral-900 px-2.5 text-xs font-semibold text-white"
                                            style={bar}
                                        >
                                            {range(dates.start, dates.end)}
                                        </span>
                                    )}
                                </Track>
                                {project.installers.map((one) => {
                                    const span = plan.people.get(one.id);
                                    const place = span
                                        ? position(span.start, span.end)
                                        : null;
                                    const clash = clashOf(one.id);

                                    return (
                                        <Fragment key={one.id}>
                                            <RowLabel
                                                title={one.name}
                                                detail={[
                                                    one.lead ? 'Lead' : null,
                                                    span
                                                        ? `${span.days} ${span.days === 1 ? 'day' : 'days'}`
                                                        : 'No dates',
                                                ]
                                                    .filter(Boolean)
                                                    .join(', ')}
                                                inset
                                            />
                                            <Track
                                                days={days}
                                                calendar={calendar}
                                            >
                                                {span && place && (
                                                    <span
                                                        className={cn(
                                                            'absolute top-1/2 flex h-7 -translate-y-1/2 items-center justify-between gap-2 truncate rounded-md px-2.5 text-xs font-semibold',
                                                            clash
                                                                ? 'border-2 border-rose-700 bg-white text-neutral-900'
                                                                : 'bg-neutral-200 text-neutral-900',
                                                        )}
                                                        style={place}
                                                    >
                                                        <span className="truncate">
                                                            {
                                                                one.name.split(
                                                                    ' ',
                                                                )[0]
                                                            }
                                                        </span>
                                                        {clash && (
                                                            <span className="flex shrink-0 items-center gap-1 text-rose-700">
                                                                <TriangleAlert
                                                                    aria-hidden={
                                                                        true
                                                                    }
                                                                    className="size-3.5"
                                                                />
                                                                Booked{' '}
                                                                {clash.days}
                                                            </span>
                                                        )}
                                                    </span>
                                                )}
                                            </Track>
                                        </Fragment>
                                    );
                                })}
                            </Fragment>
                        );
                    })}
                </div>
            </div>
            <p className="flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-neutral-200 px-5 py-3 text-[13px]">
                <Legend className="bg-sky-700" label="Delivery" />
                <Legend className="bg-neutral-900" label="Project" />
                <Legend className="bg-neutral-200" label="Installer" />
                <Legend
                    className="border-2 border-rose-700 bg-white"
                    label="Conflict"
                />
                <span className="text-quiet">
                    Sundays and holidays are not working days.
                    {schedule.holidays.length > 0 &&
                        ` Next holiday: ${schedule.holidays[0].name}, ${shortDay(schedule.holidays[0].date)}.`}
                </span>
            </p>
        </section>
    );
}

/** One row of the chart: the days behind, and its bar. */
function Track({
    days,
    calendar,
    children,
}: {
    days: string[];
    calendar: ReturnType<typeof workingDays>;
    children?: ReactNode;
}) {
    return (
        <div
            className="relative"
            style={{ gridColumn: `2 / span ${days.length}` }}
        >
            <div className="absolute inset-0 flex" aria-hidden={true}>
                {days.map((day) => (
                    <span
                        key={day}
                        className={cn(
                            'flex-1 border-l border-neutral-100',
                            !calendar.isWorking(day) && 'bg-neutral-100',
                        )}
                    />
                ))}
            </div>
            {children}
        </div>
    );
}

function RowLabel({
    title,
    detail,
    top = false,
    inset = false,
}: {
    title: string;
    detail: string;
    top?: boolean;
    inset?: boolean;
}) {
    return (
        <div
            className={cn(
                'min-h-14 border-neutral-200 py-2.5 pr-3',
                inset ? 'pl-9' : 'pl-5',
                top && 'border-t',
            )}
        >
            <p
                className={cn(
                    'truncate',
                    inset ? 'text-[13px] font-semibold' : 'font-semibold',
                )}
            >
                {title}
            </p>
            <p className="truncate text-[12px] text-quiet">{detail}</p>
        </div>
    );
}

function Legend({ className, label }: { className: string; label: string }) {
    return (
        <span className="flex items-center gap-2">
            <span
                aria-hidden={true}
                className={cn('size-3.5 rounded-sm', className)}
            />
            {label}
        </span>
    );
}
