import { useForm } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ActionDialog } from '@/components/staff/project/action-dialogs';
import {
    arrival,
    isKept,
    isLength,
    planOf,
} from '@/components/staff/project/plan';
import { Select } from '@/components/staff/select';
import {
    Field,
    FieldError,
    inputClass,
    StaffButton,
} from '@/components/staff/ui';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { cn } from '@/lib/utils';
import {
    daysBetween,
    isDay,
    isSunday,
    longDay,
    range,
    shortDay,
} from '@/lib/working-days';
import { store } from '@/routes/project/schedule';
import type { Booking, ProjectOrder, ScheduleForm } from '@/types/project';

type ProjectRow = ScheduleForm['projects'][number];

const PAST = 'Choose a day from today on.';
const DAY_OFF = 'That is a Sunday or a holiday.';

/** The name, two or three fields and the finish on one line, two to a line on a phone. */
const rowClass =
    'grid grid-cols-2 gap-x-3 gap-y-2 px-4 py-3.5 sm:grid-cols-[minmax(0,1fr)_156px_124px_104px] sm:items-end';
const nameClass =
    'text-sm font-semibold break-words max-sm:col-span-2 sm:pb-[11px]';
const linkClass =
    'min-h-11 cursor-pointer rounded-sm text-[13px] font-semibold underline underline-offset-4 outline-none focus-visible:ring-2 focus-visible:ring-neutral-950';

/** The dates without the installer's days, to see whether the client has to answer again. */
const clientDates = (data: ScheduleForm) =>
    JSON.stringify([
        data.delivery_date,
        data.delivery_time,
        Number(data.delivery_hours),
        data.projects.map((row) => [
            row.id,
            row.starts_on,
            Number(row.days),
            [...row.extra].sort(),
        ]),
    ]);

const isSame = (
    one: ScheduleForm['installer'],
    other: ScheduleForm['installer'],
) =>
    one?.starts_on === other?.starts_on &&
    Number(one?.days) === Number(other?.days);

/** Sets, sets again or changes the dates: the delivery, each project and the installer's days. */
export function DatesDialog({
    order,
    onAsk,
    onClose,
    canWait = false,
}: {
    order: ProjectOrder;
    /** Opens the window that asks for another installer. */
    onAsk: (booking: Booking) => void;
    onClose: () => void;
    /** It opened by itself because the order is delayed, so they can also do it later. */
    canWait?: boolean;
}) {
    const { schedule, progress, stage, note } = order;
    const { reference, client, installer, today, max_hours, max_days } =
        schedule;
    const saved = schedule.form;
    const form = useForm<ScheduleForm>(saved);
    const { data } = form;
    const errors = form.errors as Record<string, string | undefined>;
    // The installer's days follow the projects until they get days of their own.
    const [follows, setFollows] = useState(
        () =>
            saved.installer === null ||
            isSame(planOf(schedule, saved, true).installer, saved.installer),
    );
    const plan = planOf(schedule, data, follows);
    const { calendar, person, span } = plan;
    // They cannot follow projects that began before today, unless they did already.
    const canSwitch =
        span !== null &&
        (follows ||
            span.start >= today ||
            span.start === saved.installer?.starts_on);
    const was = planOf(schedule, saved).done;
    const arrives = arrival(data, max_hours);

    const change = (next: Partial<ScheduleForm>) => {
        form.clearErrors();
        form.setData({ ...data, ...next });
    };
    const changeProject = (id: number, next: Partial<ProjectRow>) =>
        change({
            projects: data.projects.map((row) =>
                row.id === id ? { ...row, ...next } : row,
            ),
        });

    /** What is wrong with a project, before the server says so. */
    const problemOf = (row: ProjectRow) => {
        const kept = isKept(schedule, row.id, row.starts_on);
        // Work that began before the delivery ended can stay as it is.
        const hasStarted =
            stage === 'work' &&
            !progress.projects.some(
                (one) => one.id === row.id && one.state.label === 'Not started',
            );
        const dates = plan.projects.get(row.id);
        const outside = dates
            ? row.extra.find((day) => day < dates.start || day > dates.end)
            : undefined;

        if (!isDay(row.starts_on)) {
            return 'Choose when it starts.';
        }

        if (row.starts_on < today && !kept) {
            return PAST;
        }

        if (!isLength(row.days, max_days)) {
            return `Between 1 and ${max_days} working days.`;
        }

        if (!kept && !calendar.isWorking(row.starts_on, row.extra)) {
            return `${DAY_OFF} Add it below, or choose another day.`;
        }

        if (!hasStarted && arrives && row.starts_on < arrives) {
            return `The ${schedule.pickup ? 'pickup' : 'delivery'} ends on ${longDay(arrives)}. Start on that day or later.`;
        }

        return outside && dates
            ? `${shortDay(outside)} is outside ${range(dates.start, dates.end)}. Take it off, or change the dates.`
            : undefined;
    };

    const deliveryProblem = schedule.delivery_settled
        ? undefined
        : !isDay(data.delivery_date)
          ? 'Choose the date.'
          : data.delivery_date < today &&
              (data.delivery_date !== saved.delivery_date ||
                  data.delivery_time !== saved.delivery_time)
            ? PAST
            : !isLength(data.delivery_hours, max_hours)
              ? `Between 1 and ${max_hours} hours.`
              : undefined;
    const installerProblem =
        follows || !installer || !span
            ? undefined
            : !person
              ? 'Choose when they start and how many days.'
              : person.start < span.start || person.end > span.end
                ? `Keep the days within the project dates, ${range(span.start, span.end)}.`
                : person.start >= today &&
                    !calendar.isWorking(person.start, span.extra)
                  ? `${DAY_OFF} Choose another day.`
                  : person.start < today &&
                      person.start !== saved.installer?.starts_on
                    ? PAST
                    : undefined;

    const rows = data.projects.flatMap((row, index) => {
        const project = schedule.projects.find((one) => one.id === row.id);

        return project
            ? {
                  row,
                  index,
                  project,
                  problem: project.settled ? undefined : problemOf(row),
              }
            : [];
    });
    const open = rows.filter(({ project }) => !project.settled);

    const hasProblem =
        !!deliveryProblem ||
        !!installerProblem ||
        rows.some(({ problem }) => problem);
    const isChanged = clientDates(data) !== clientDates(saved);
    const sends = schedule.must_send || isChanged;
    const needsReason = schedule.needs_reason && sends;
    const onlyInstaller = !sends && !isSame(plan.installer, saved.installer);
    const blocker = hasProblem
        ? 'Fix the dates marked in red first.'
        : plan.clashes.length > 0
          ? installer?.change_asked
              ? 'Move the dates, or wait for another installer, to send.'
              : 'Move the dates or ask for another installer to send.'
          : !sends && !onlyInstaller
            ? 'Nothing changed yet.'
            : needsReason && data.reason.trim() === ''
              ? 'Say why the dates change.'
              : null;

    const late =
        plan.done && schedule.target_date
            ? daysBetween(schedule.target_date, plan.done)
            : 0;

    return (
        <ActionDialog
            title={`${stage === 'schedule' ? 'Set the dates' : stage === 'another' ? 'Set new dates' : 'Change the dates'} for ${reference}`}
            description={
                stage === 'schedule'
                    ? `${client} approves them or asks for another date.`
                    : stage === 'another'
                      ? note
                          ? `${note.title}: ${note.text}`
                          : `${client} asked for another date.`
                      : schedule.needs_reason
                        ? `The approved dates stay in force until ${client} accepts the new ones.${canWait ? ' If you do not know the new dates yet, choose Later.' : ''}`
                        : `${client} is still checking the last dates. New ones take their place.`
            }
            cancel={canWait ? 'Later' : undefined}
            confirm={
                onlyInstaller ? 'Save installation days' : 'Send to client'
            }
            disabled={form.processing || blocker !== null}
            onConfirm={() => {
                form.transform((typed) => ({
                    ...typed,
                    installer: plan.installer,
                }));
                form.submit(store(reference), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(onClose),
                });
            }}
            onClose={onClose}
            className="sm:max-w-[680px]"
        >
            <div className="divide-y divide-neutral-200 rounded-md border border-neutral-200">
                {schedule.delivery_settled ? (
                    <Settled
                        name={schedule.pickup ? 'Pickup' : 'Delivery'}
                        text={schedule.delivery_settled}
                        error={
                            errors.delivery_date ??
                            errors.delivery_time ??
                            errors.delivery_hours
                        }
                    />
                ) : (
                    <div
                        role="group"
                        aria-label={schedule.pickup ? 'Pickup' : 'Delivery'}
                        className={rowClass}
                    >
                        <p className={nameClass}>
                            {schedule.pickup ? 'Pickup' : 'Delivery'}
                        </p>
                        <Cell id="delivery-date" label="Date">
                            <input
                                id="delivery-date"
                                type="date"
                                min={minOf(saved.delivery_date, today)}
                                value={data.delivery_date}
                                onChange={(event) =>
                                    change({
                                        delivery_date: event.target.value,
                                    })
                                }
                                aria-describedby="delivery-error"
                                className={inputClass}
                            />
                        </Cell>
                        <Cell id="delivery-time" label="Time">
                            <Select
                                id="delivery-time"
                                value={data.delivery_time}
                                onChange={(event) =>
                                    change({
                                        delivery_time: event.target.value,
                                    })
                                }
                                aria-describedby="delivery-error"
                            >
                                {schedule.times.map((time) => (
                                    <option key={time.value} value={time.value}>
                                        {time.label}
                                    </option>
                                ))}
                            </Select>
                        </Cell>
                        <Cell
                            id="delivery-hours"
                            label="Takes"
                            className="max-sm:col-span-2"
                        >
                            <span className="relative block">
                                <input
                                    id="delivery-hours"
                                    type="number"
                                    inputMode="numeric"
                                    min={1}
                                    max={max_hours}
                                    aria-label={`How many hours the ${schedule.pickup ? 'pickup' : 'delivery'} takes`}
                                    value={data.delivery_hours}
                                    onChange={(event) =>
                                        change({
                                            delivery_hours: event.target.value,
                                        })
                                    }
                                    aria-describedby="delivery-error"
                                    className={cn(inputClass, 'pr-9')}
                                />
                                <span
                                    aria-hidden={true}
                                    className="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-quiet"
                                >
                                    hr
                                </span>
                            </span>
                        </Cell>
                        <RowError
                            id="delivery-error"
                            message={
                                deliveryProblem ??
                                errors.delivery_date ??
                                errors.delivery_time ??
                                errors.delivery_hours
                            }
                        />
                    </div>
                )}

                {rows.map(({ row, index, project, problem }) => {
                    const key = `projects.${index}`;
                    const error =
                        problem ??
                        errors[`${key}.starts_on`] ??
                        errors[`${key}.days`] ??
                        errors[`${key}.extra`];
                    const dates = plan.projects.get(row.id);

                    return project.settled ? (
                        <Settled
                            key={row.id}
                            name={project.name}
                            text={project.settled}
                            error={error}
                        />
                    ) : (
                        <div
                            key={row.id}
                            role="group"
                            aria-label={project.name}
                            className={rowClass}
                        >
                            <p className={nameClass}>{project.name}</p>
                            <Cell id={`${key}-starts`} label="Starts">
                                <input
                                    id={`${key}-starts`}
                                    type="date"
                                    min={minOf(
                                        saved.projects[index]?.starts_on,
                                        today,
                                    )}
                                    value={row.starts_on}
                                    onChange={(event) =>
                                        changeProject(row.id, {
                                            starts_on: event.target.value,
                                        })
                                    }
                                    aria-describedby={`${key}-error`}
                                    className={inputClass}
                                />
                            </Cell>
                            <Cell id={`${key}-days`} label="Working days">
                                <input
                                    id={`${key}-days`}
                                    type="number"
                                    inputMode="numeric"
                                    min={1}
                                    max={max_days}
                                    value={row.days}
                                    onChange={(event) =>
                                        changeProject(row.id, {
                                            days: event.target.value,
                                        })
                                    }
                                    aria-describedby={`${key}-error`}
                                    className={inputClass}
                                />
                            </Cell>
                            <Finish day={dates?.end} />
                            {row.extra.length > 0 && (
                                <ul
                                    aria-label={`Sundays and holidays worked on ${project.name}`}
                                    className="col-span-full flex flex-wrap gap-2"
                                >
                                    {row.extra.map((day) => (
                                        <li
                                            key={day}
                                            className="flex min-h-8 items-center gap-1 rounded-md border border-neutral-300 pr-1 pl-2.5 text-[13px]"
                                        >
                                            {longDay(day)}
                                            {/* A small cross that is still easy to tap. */}
                                            <button
                                                type="button"
                                                aria-label={`Take off ${longDay(day)}`}
                                                onClick={() =>
                                                    changeProject(row.id, {
                                                        extra: row.extra.filter(
                                                            (one) =>
                                                                one !== day,
                                                        ),
                                                    })
                                                }
                                                className="relative grid size-7 cursor-pointer place-items-center rounded-md outline-none after:absolute after:-inset-2 hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-950"
                                            >
                                                <X
                                                    aria-hidden={true}
                                                    className="size-3.5"
                                                />
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <RowError id={`${key}-error`} message={error} />
                        </div>
                    );
                })}

                {installer && (
                    <div
                        className={cn(plan.clashes.length > 0 && 'bg-rose-50')}
                    >
                        <div className="flex flex-wrap items-center justify-between gap-x-3 px-4 py-2 text-sm">
                            <div className="min-w-0 flex-[1_1_200px]">
                                <p className="font-semibold break-words">
                                    {installer.name}{' '}
                                    <span className="font-normal text-quiet">
                                        installer
                                    </span>
                                </p>
                                <div
                                    aria-live="polite"
                                    className="text-[13px] text-quiet"
                                >
                                    {plan.clashes.length > 0
                                        ? plan.clashes.map((one) => (
                                              <p
                                                  key={`${one.reference}-${one.from}`}
                                                  className="font-medium text-rose-700"
                                              >
                                                  Booked on {one.reference}{' '}
                                                  until {shortDay(one.to)}
                                              </p>
                                          ))
                                        : person
                                          ? `${range(person.start, person.end)}, free on these days`
                                          : 'Their days follow the project dates.'}
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center gap-x-4">
                                {plan.installer && canSwitch && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            change({
                                                installer: plan.installer,
                                            });
                                            setFollows(!follows);
                                        }}
                                        className={linkClass}
                                    >
                                        {follows
                                            ? 'Change days'
                                            : 'Follow the projects'}
                                    </button>
                                )}
                                {installer.change_asked ? (
                                    <p className="py-2 text-[13px] font-semibold">
                                        Asked for another installer
                                    </p>
                                ) : (
                                    plan.clashes.length > 0 && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                onAsk(plan.clashes[0])
                                            }
                                            className={linkClass}
                                        >
                                            Ask for another
                                        </button>
                                    )
                                )}
                            </div>
                        </div>
                        {!follows && data.installer && (
                            <div
                                role="group"
                                aria-label={`Days of ${installer.name}`}
                                className={cn(rowClass, 'pt-1')}
                            >
                                <p className={cn(nameClass, 'max-sm:hidden')}>
                                    On site
                                </p>
                                <Cell id="installer-starts" label="Starts">
                                    <input
                                        id="installer-starts"
                                        type="date"
                                        min={span?.start}
                                        max={span?.end}
                                        value={data.installer.starts_on}
                                        onChange={(event) =>
                                            change({
                                                installer: {
                                                    starts_on:
                                                        event.target.value,
                                                    days: data.installer!.days,
                                                },
                                            })
                                        }
                                        aria-describedby="installer-error"
                                        className={inputClass}
                                    />
                                </Cell>
                                <Cell id="installer-days" label="Working days">
                                    <input
                                        id="installer-days"
                                        type="number"
                                        inputMode="numeric"
                                        min={1}
                                        max={max_days}
                                        value={data.installer.days}
                                        onChange={(event) =>
                                            change({
                                                installer: {
                                                    starts_on:
                                                        data.installer!
                                                            .starts_on,
                                                    days: event.target.value,
                                                },
                                            })
                                        }
                                        aria-describedby="installer-error"
                                        className={inputClass}
                                    />
                                </Cell>
                                <Finish day={person?.end} />
                            </div>
                        )}
                        <div className="px-4 pb-2 empty:hidden">
                            <RowError
                                id="installer-error"
                                message={
                                    installerProblem ??
                                    errors.installer ??
                                    errors['installer.starts_on'] ??
                                    errors['installer.days']
                                }
                            />
                        </div>
                    </div>
                )}
            </div>

            {open.length > 0 && (
                <DayOff
                    projects={open.map(({ row, project }) => ({
                        id: row.id,
                        name: project.name,
                    }))}
                    min={today}
                    problemOf={(id, day) => {
                        const row = data.projects.find((one) => one.id === id);

                        if (!row || day === '') {
                            return null;
                        }

                        if (!isSunday(day) && !calendar.isHoliday(day)) {
                            return 'Add only a Sunday or a holiday.';
                        }

                        if (row.extra.includes(day)) {
                            return 'Already added.';
                        }

                        if (
                            !isDay(row.starts_on) ||
                            !isLength(row.days, max_days)
                        ) {
                            return 'Set the dates of the project first.';
                        }

                        const end = calendar.end(
                            row.starts_on,
                            Number(row.days),
                            [...row.extra, day],
                        );

                        return day < row.starts_on || day > end
                            ? `Choose a day from ${range(row.starts_on, end)}.`
                            : null;
                    }}
                    onAdd={(id, day) => {
                        const row = data.projects.find((one) => one.id === id);

                        changeProject(id, {
                            extra: [...(row?.extra ?? []), day].sort(),
                        });
                    }}
                />
            )}

            {needsReason && (
                <Field
                    id="dates-reason"
                    label="Why the dates change"
                    error={errors.reason}
                    hint="Required. The client sees it."
                >
                    <textarea
                        id="dates-reason"
                        rows={2}
                        required
                        maxLength={500}
                        value={data.reason}
                        onChange={(event) =>
                            change({ reason: event.target.value })
                        }
                        aria-invalid={!!errors.reason}
                        className={inputClass}
                    />
                </Field>
            )}

            <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-0.5 rounded-md bg-neutral-100 px-4 py-3">
                <p className="text-sm font-semibold">
                    {plan.done
                        ? `Planned finish ${longDay(plan.done)}`
                        : 'No planned finish yet'}
                </p>
                <p className="text-[13px] text-neutral-600">
                    {(stage === 'sent' || stage === 'work') &&
                        was &&
                        plan.done !== was &&
                        `Was ${longDay(was)}. `}
                    {schedule.target_date
                        ? `Client wants it by ${shortDay(schedule.target_date)}`
                        : 'The client gave no target date'}
                    {late > 0 && (
                        <span className="font-semibold text-rose-700">
                            , {late} {late === 1 ? 'day' : 'days'} late
                        </span>
                    )}
                </p>
            </div>

            {(blocker || onlyInstaller) && (
                <p
                    aria-live="polite"
                    className={cn(
                        '-mt-1 text-[13px]',
                        hasProblem || plan.clashes.length > 0
                            ? 'font-semibold text-amber-800'
                            : 'text-quiet',
                    )}
                >
                    {blocker ??
                        'Only the installation days change, so the client is not asked again.'}
                </p>
            )}
        </ActionDialog>
    );
}

/** From today on, but a past date that was saved stays valid. */
const minOf = (saved: string | undefined, today: string) =>
    saved && saved < today ? saved : today;

function Cell({
    id,
    label,
    className,
    children,
}: {
    id: string;
    label: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div className={cn('min-w-0', className)}>
            <label htmlFor={id} className="mb-1 block text-xs text-quiet">
                {label}
            </label>
            {children}
        </div>
    );
}

function Finish({ day }: { day: string | undefined }) {
    return (
        <p className="text-sm max-sm:col-span-2 sm:pb-3">
            <span className="text-xs text-quiet sm:block">Finishes </span>
            <strong className="font-semibold">
                {day ? longDay(day) : 'No date yet'}
            </strong>
        </p>
    );
}

function RowError({ id, message }: { id: string; message?: string }) {
    return message ? (
        <div id={id} className="col-span-full">
            <FieldError message={message} />
        </div>
    ) : null;
}

/** What is done already: one grey line, without fields. */
function Settled({
    name,
    text,
    error,
}: {
    name: string;
    text: string;
    error?: string;
}) {
    return (
        <div className="px-4 py-3.5 text-sm text-quiet">
            <p className="flex justify-between gap-3">
                <span className="min-w-0 break-words">{name}</span>
                <span className="shrink-0">{text}</span>
            </p>
            <FieldError message={error} />
        </div>
    );
}

/** Adds a Sunday or a holiday that is worked to one of the projects. */
function DayOff({
    projects,
    min,
    problemOf,
    onAdd,
}: {
    projects: { id: number; name: string }[];
    min: string;
    problemOf: (id: number, day: string) => string | null;
    onAdd: (id: number, day: string) => void;
}) {
    const [isOpen, setIsOpen] = useState(false);
    const [id, setId] = useState(projects[0].id);
    const [day, setDay] = useState('');
    const problem = problemOf(id, day);
    const close = () => {
        setIsOpen(false);
        setDay('');
    };

    if (!isOpen) {
        return (
            <button
                type="button"
                onClick={() => setIsOpen(true)}
                className={cn(linkClass, '-my-2.5 justify-self-start')}
            >
                Work on a Sunday or holiday
            </button>
        );
    }

    return (
        <div
            role="group"
            aria-label="Work on a Sunday or holiday"
            className="flex flex-col gap-2 rounded-md border border-neutral-200 px-4 py-3.5"
        >
            <div className="flex flex-wrap items-end gap-x-3 gap-y-2">
                {projects.length > 1 && (
                    <Cell
                        id="day-off-project"
                        label="Project"
                        className="flex-[1_1_160px]"
                    >
                        <Select
                            id="day-off-project"
                            value={id}
                            onChange={(event) =>
                                setId(Number(event.target.value))
                            }
                        >
                            {projects.map((project) => (
                                <option key={project.id} value={project.id}>
                                    {project.name}
                                </option>
                            ))}
                        </Select>
                    </Cell>
                )}
                <Cell
                    id="day-off"
                    label="Sunday or holiday"
                    className="flex-[1_1_156px]"
                >
                    <input
                        id="day-off"
                        type="date"
                        min={min}
                        value={day}
                        onChange={(event) => setDay(event.target.value)}
                        aria-invalid={problem !== null}
                        aria-describedby="day-off-error"
                        className={inputClass}
                    />
                </Cell>
                <div className="flex gap-2">
                    <StaffButton
                        size="tap"
                        disabled={!isDay(day) || problem !== null}
                        onClick={() => {
                            onAdd(id, day);
                            close();
                        }}
                    >
                        Add
                    </StaffButton>
                    <StaffButton size="tap" variant="outline" onClick={close}>
                        Cancel
                    </StaffButton>
                </div>
            </div>
            <RowError id="day-off-error" message={problem ?? undefined} />
        </div>
    );
}
