import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { createContext, useContext, useState } from 'react';
import type { ReactNode } from 'react';
import {
    kinds,
    look,
    standing,
    states,
} from '@/components/staff/calendar-looks';
import {
    CalendarWindowDialog,
    ScheduleDialog,
    windowButtons,
} from '@/components/staff/calendar-window';
import { StaffButton } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import type {
    CalendarData,
    CalendarDay,
    CalendarState,
    CalendarVisit,
} from '@/types/calendar';

/** What its entries share: the client's words, and opening a window of a schedule or of a whole day. */
const Shared = createContext<{
    isClient: boolean;
    open: (visit: CalendarVisit) => void;
    openDay: (date: string) => void;
}>({ isClient: false, open: () => {}, openDay: () => {} });

/** Shown across the top of a day, without a time of its own. */
const allDay = (visit: CalendarVisit) => visit.minutes === 0;

type Run = {
    visit: CalendarVisit;
    /** The column it starts in, from 0. */
    start: number;
    span: number;
    lane: number;
};

/**
 * Joins the days of one bar that follow each other into one run, and stacks
 * the runs that overlap. A Sunday off breaks a run in two.
 */
function runs(days: CalendarDay[], visits: CalendarVisit[]): Run[] {
    const at = new Map(days.map((day, index) => [day.date, index]));
    const bars = new Map<string, { visit: CalendarVisit; at: number }[]>();

    for (const visit of visits) {
        const column = at.get(visit.day);

        if (column !== undefined) {
            bars.set(visit.bar, [
                ...(bars.get(visit.bar) ?? []),
                { visit, at: column },
            ]);
        }
    }

    const found: Omit<Run, 'lane'>[] = [];

    for (const days of bars.values()) {
        days.sort((one, other) => one.at - other.at);

        for (const day of days) {
            const last = found.at(-1);

            if (
                last &&
                last.visit.bar === day.visit.bar &&
                last.start + last.span === day.at
            ) {
                last.span += 1;
            } else {
                found.push({ visit: day.visit, start: day.at, span: 1 });
            }
        }
    }

    found.sort(
        (one, other) =>
            one.start - other.start ||
            other.span - one.span ||
            one.visit.start - other.visit.start,
    );

    const lanes: number[] = [];

    return found.map((run) => {
        const free = lanes.findIndex((until) => until < run.start);
        const lane = free === -1 ? lanes.length : free;
        lanes[lane] = run.start + run.span - 1;

        return { ...run, lane };
    });
}

/** What a day holds: what has a time first, then the bars. */
const onDay = (visits: CalendarVisit[], date: string) =>
    visits
        .filter((visit) => visit.day === date)
        .sort((one, other) => Number(allDay(one)) - Number(allDay(other)));

/** "Friday, January 15" */
const dayName = (date: string, weekday: 'long' | undefined = 'long') =>
    new Date(`${date}T00:00:00`).toLocaleDateString('en-US', {
        weekday,
        month: 'long',
        day: 'numeric',
    });

/** A month of visits, work and target dates. On a phone each day has marks, and a tap lists what it holds. */
export function VisitCalendar({ calendar }: { calendar: CalendarData }) {
    const { days, title, today, visits, is_client: isClient } = calendar;
    const [opened, setOpened] = useState<CalendarVisit | null>(null);
    const [openedDay, setOpenedDay] = useState<string | null>(null);
    const details = opened && calendar.windows[opened.bar];
    const own = openedDay ? onDay(visits, openedDay) : [];
    const go = (day: string) =>
        router.reload({ data: { day }, only: ['calendar'] });

    return (
        <Shared.Provider
            value={{
                isClient,
                open: (visit) => {
                    setOpenedDay(null);
                    setOpened(visit);
                },
                openDay: setOpenedDay,
            }}
        >
            <section
                aria-label="Calendar"
                className="min-w-0 rounded-md border border-neutral-200"
            >
                <div className="flex items-center justify-between gap-3 border-b border-neutral-200 px-4 py-3 lg:px-5">
                    <h2 aria-live="polite" className="text-base font-semibold">
                        {title}
                    </h2>
                    <div className="flex gap-1">
                        <StaffButton
                            variant="outline"
                            size="tap"
                            aria-label="Earlier"
                            onClick={() => go(calendar.previous)}
                            className="w-11 px-0"
                        >
                            <ChevronLeft
                                aria-hidden={true}
                                className="size-4"
                            />
                        </StaffButton>
                        <StaffButton
                            variant="outline"
                            size="tap"
                            onClick={() => go(today)}
                        >
                            Today
                        </StaffButton>
                        <StaffButton
                            variant="outline"
                            size="tap"
                            aria-label="Later"
                            onClick={() => go(calendar.next)}
                            className="w-11 px-0"
                        >
                            <ChevronRight
                                aria-hidden={true}
                                className="size-4"
                            />
                        </StaffButton>
                    </div>
                </div>

                <div className="hidden lg:block">
                    <MonthGrid days={days} visits={visits} />
                </div>
                <div className="lg:hidden">
                    {/* Another month starts again on its own day. */}
                    <PhoneMonth key={calendar.day} calendar={calendar} />
                    {isClient && <Coming calendar={calendar} />}
                </div>

                <Legend calendar={calendar} />
            </section>
            {openedDay && (
                <ScheduleDialog
                    name="All schedules"
                    title={dayName(openedDay)}
                    text={`${own.length} ${own.length === 1 ? 'schedule' : 'schedules'}`}
                    rows={[]}
                    onClose={() => setOpenedDay(null)}
                >
                    <DayList visits={own} windows={calendar.windows} />
                    <div className={windowButtons}>
                        <StaffButton
                            variant="outline"
                            size="tap"
                            onClick={() => setOpenedDay(null)}
                        >
                            Close
                        </StaffButton>
                    </div>
                </ScheduleDialog>
            )}
            {opened && details && (
                <CalendarWindowDialog
                    visit={opened}
                    details={details}
                    isClient={isClient}
                    onClose={() => setOpened(null)}
                />
            )}
        </Shared.Provider>
    );
}

/** What each colour is, and what each style says. Only the kinds its role can see. */
function Legend({ calendar }: { calendar: CalendarData }) {
    const isClient = calendar.is_client;
    const row = (
        title: string,
        items: { label: string; className: string; icon: ReactNode }[],
    ) => (
        <div className="flex flex-wrap items-center gap-x-5 gap-y-2">
            <h3 className="w-full font-sans font-semibold lg:w-26">{title}</h3>
            <ul className="flex flex-[1_1_200px] flex-wrap gap-x-5 gap-y-2">
                {items.map(({ label, className, icon }) => (
                    <li key={label} className="flex items-center gap-2">
                        <span
                            aria-hidden={true}
                            className={cn(
                                'grid size-5 shrink-0 place-items-center rounded [&_svg]:size-3',
                                className,
                            )}
                        >
                            {icon}
                        </span>
                        {label}
                    </li>
                ))}
            </ul>
        </div>
    );

    return (
        <div
            role="group"
            aria-label="Legend"
            className="flex flex-col gap-3.5 border-t border-neutral-200 px-4 py-4 text-[13px] lg:px-5"
        >
            {row(
                'What it is',
                calendar.kinds.map((kind) => {
                    const { icon: Icon, label } = kinds[kind];

                    return {
                        label:
                            isClient && kind === 'target'
                                ? 'Your target date'
                                : label,
                        className: look(kind, 'confirmed'),
                        icon: <Icon />,
                    };
                }),
            )}
            {row(
                'How it stands',
                (Object.keys(states) as CalendarState[])
                    // What needs attention is for the staff.
                    .filter((state) => !isClient || state !== 'attention')
                    .map((state) => {
                        const { icon: Icon, label } = states[state];

                        return {
                            label,
                            className: look('target', state),
                            icon: Icon && <Icon strokeWidth={2.5} />,
                        };
                    }),
            )}
        </div>
    );
}

/** One schedule: it opens its window, or the page it links to. */
function VisitLink({
    visit,
    className,
    style,
    children,
}: {
    visit: CalendarVisit;
    className: string;
    style?: React.CSSProperties;
    children: ReactNode;
}) {
    const { open } = useContext(Shared);
    const label = [
        times(visit),
        visit.name,
        visit.kind === 'project' && visit.name !== 'Project days'
            ? 'project days'
            : null,
        visit.who,
        standing(visit),
    ]
        .filter(Boolean)
        .join(', ');
    const shared = {
        'aria-label': label,
        title: label,
        style,
        className: cn(
            'cursor-pointer text-left outline-none hover:opacity-90 focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-1',
            className,
        ),
    };

    return visit.url ? (
        <Link href={visit.url} preserveScroll {...shared}>
            {children}
        </Link>
    ) : (
        <button type="button" onClick={() => open(visit)} {...shared}>
            {children}
        </button>
    );
}

/** "10:00 AM to 12:00 PM" */
function times({ time, start, minutes }: CalendarVisit): string | null {
    const end = (start + minutes) % 1440;
    const hour = Math.floor(end / 60);

    return (
        time &&
        `${time} to ${hour % 12 || 12}:${String(end % 60).padStart(2, '0')} ${hour < 12 ? 'AM' : 'PM'}`
    );
}

function StateIcon({
    state,
    className,
}: {
    state: CalendarState;
    className?: string;
}) {
    const Icon = states[state].icon;

    return (
        Icon && (
            <Icon
                aria-hidden={true}
                strokeWidth={2.5}
                className={cn('size-3 shrink-0', className)}
            />
        )
    );
}

/** What a bar says first. One that is late or on hold says so before its name. */
function lead({ kind, name, state, word }: CalendarVisit): string {
    if (!word || state === 'done' || state === 'waiting') {
        return name;
    }

    if (kind === 'completion') {
        return state === 'delayed' ? 'Delayed completion' : word;
    }

    return `${word}: ${name}`;
}

/** An entry on two or three lines, for a client: its time and name, whose it is, and how it stands. */
function Entry({ visit }: { visit: CalendarVisit }) {
    return (
        <>
            <span className="flex min-w-0 items-center gap-1">
                <StateIcon state={visit.state} />
                <span className="truncate">
                    {visit.time
                        ? `${visit.time.replace(/ [AP]M$/, '')} ${visit.name}`
                        : lead(visit)}
                </span>
            </span>
            <strong className="block truncate font-semibold">
                {visit.who}
            </strong>
            {!allDay(visit) && visit.word && (
                <span className="block truncate font-bold">{visit.word}</span>
            )}
        </>
    );
}

/** An entry on one line, for a month. Its icon says what it is, so the colour is not alone. */
function Line({ visit }: { visit: CalendarVisit }) {
    const Icon = kinds[visit.kind].icon;
    const text =
        visit.time ??
        (visit.kind === 'project' ||
        visit.kind === 'installer' ||
        visit.state === 'delayed'
            ? lead(visit)
            : null);

    return (
        <span className="flex min-w-0 items-center gap-1">
            <Icon aria-hidden={true} className="size-[11px] shrink-0" />
            <StateIcon state={visit.state} className="size-[11px]" />
            <span className="truncate">
                {text && `${text}${visit.time ? ' ' : ', '}`}
                <strong className="font-semibold">{visit.who}</strong>
            </span>
        </span>
    );
}

/** The bars a week shows, so what has a time keeps its place under them. */
const BARS = 3;

/** The lines a day shows. The rest opens in the window of that day. */
const LINES = 5;

/** The bars of a week, then what has a time under the last bar of its own day. */
function Lanes({
    days,
    visits,
}: {
    days: CalendarDay[];
    visits: CalendarVisit[];
}) {
    const { isClient, openDay } = useContext(Shared);
    const bars = runs(days, visits.filter(allDay));
    const placed = bars.filter((run) => run.lane < BARS);
    const more: { date: string; column: number; row: number; count: number }[] =
        [];
    let rows = Math.max(0, ...placed.map((run) => run.lane + 1));

    days.forEach(({ date }, column) => {
        const covers = (run: Run) =>
            run.start <= column && column < run.start + run.span;
        const under = Math.max(
            0,
            ...placed
                .filter((run) => allDay(run.visit) && covers(run))
                .map((run) => run.lane + 1),
        );
        const timed = visits.filter(
            (visit) => visit.day === date && !allDay(visit),
        );
        const shown = timed.slice(0, LINES - under);
        const count =
            timed.length -
            shown.length +
            bars.filter((run) => run.lane >= BARS && covers(run)).length;
        const row = under + shown.length;

        shown.forEach((visit, index) =>
            placed.push({
                visit,
                start: column,
                span: 1,
                lane: under + index,
            }),
        );

        if (count > 0) {
            more.push({ date, column, row, count });
        }

        rows = Math.max(rows, row + (count > 0 ? 1 : 0));
    });

    return (
        <div
            className="grid min-h-[72px] gap-y-1 py-[3px]"
            style={{
                gridTemplateColumns: `repeat(${days.length}, minmax(0, 1fr))`,
                // The last row takes what is left, so a bar keeps its own height.
                gridTemplateRows: `${'auto '.repeat(rows)}1fr`,
            }}
        >
            {days.map((day, index) => (
                <span
                    key={day.date}
                    aria-hidden={true}
                    className={cn(
                        'border-l border-neutral-200',
                        (day.is_today || !day.in_month) && 'bg-neutral-100',
                    )}
                    style={{
                        gridColumn: index + 1,
                        gridRow: `1 / span ${rows + 1}`,
                        margin: '-3px 0',
                    }}
                />
            ))}
            {placed.map((run) => (
                <VisitLink
                    key={run.visit.key}
                    visit={run.visit}
                    className={cn(
                        'relative mx-[3px] block min-w-0 overflow-hidden rounded px-1.5 text-xs/[1.3]',
                        isClient ? 'py-1' : 'py-0.5',
                        look(run.visit.kind, run.visit.state),
                    )}
                    style={{
                        gridColumn: `${run.start + 1} / span ${run.span}`,
                        gridRow: run.lane + 1,
                    }}
                >
                    {isClient ? (
                        <Entry visit={run.visit} />
                    ) : (
                        <Line visit={run.visit} />
                    )}
                </VisitLink>
            ))}
            {more.map(({ date, column, row, count }) => (
                <button
                    key={date}
                    type="button"
                    aria-label={`${count} more on ${dayName(date)}`}
                    onClick={() => openDay(date)}
                    className="relative mx-[3px] cursor-pointer rounded px-1.5 py-0.5 text-left text-xs/[1.3] font-bold underline outline-none hover:bg-neutral-200 focus-visible:ring-2 focus-visible:ring-neutral-950"
                    style={{ gridColumn: column + 1, gridRow: row + 1 }}
                >
                    +{count} more
                </button>
            ))}
        </div>
    );
}

/** A month as weeks, each with its bars. */
function MonthGrid({
    days,
    visits,
}: {
    days: CalendarDay[];
    visits: CalendarVisit[];
}) {
    const weeks = Array.from({ length: Math.ceil(days.length / 7) }, (_, w) =>
        days.slice(w * 7, w * 7 + 7),
    );

    return (
        <div>
            <div className="grid grid-cols-7">
                {weeks[0]?.map((day) => (
                    <p
                        key={day.date}
                        className="border-l border-neutral-200 py-2 text-center text-xs text-quiet"
                    >
                        {day.weekday}
                    </p>
                ))}
            </div>
            {weeks.map((week) => (
                <div key={week[0].date} className="border-t border-neutral-200">
                    <div className="grid grid-cols-7">
                        {week.map((day) => (
                            <div
                                key={day.date}
                                className={cn(
                                    'min-w-0 border-l border-neutral-200 px-1.5 pt-1.5',
                                    (day.is_today || !day.in_month) &&
                                        'bg-neutral-100',
                                )}
                            >
                                <div className="flex items-center gap-1.5">
                                    <span
                                        className={cn(
                                            'grid size-8 shrink-0 place-items-center rounded-full font-display text-sm font-semibold',
                                            !day.in_month && 'text-quiet',
                                            day.is_today &&
                                                'bg-neutral-900 text-white',
                                        )}
                                    >
                                        {day.number}
                                    </span>
                                    {day.is_today && (
                                        <span className="text-xs text-quiet">
                                            Today
                                        </span>
                                    )}
                                </div>
                                {day.holiday && (
                                    <p
                                        title={day.holiday}
                                        className="truncate px-1.5 text-xs text-quiet"
                                    >
                                        {day.holiday}
                                    </p>
                                )}
                            </div>
                        ))}
                    </div>
                    <Lanes
                        days={week}
                        visits={visits.filter((visit) =>
                            week.some((day) => day.date === visit.day),
                        )}
                    />
                </div>
            ))}
        </div>
    );
}

/** The schedules of one day, each with its time or its last day. */
function DayList({
    visits,
    windows,
}: {
    visits: CalendarVisit[];
    windows: CalendarData['windows'];
}) {
    // The window has the whole span, also past the days shown here.
    const until = (visit: CalendarVisit) => {
        const last = allDay(visit)
            ? windows[visit.bar]?.when.split(' to ')[1]
            : undefined;

        return last ? `, until ${last}` : '';
    };

    return (
        <ul className="flex flex-col gap-2">
            {visits.map((visit) => (
                <li key={visit.key}>
                    <VisitLink
                        visit={visit}
                        className={cn(
                            'block w-full rounded-md px-3 py-2.5 text-[15px]/[1.35]',
                            look(visit.kind, visit.state),
                        )}
                    >
                        <span className="flex items-center gap-1.5 text-[13px]">
                            <StateIcon
                                state={visit.state}
                                className="size-3.5"
                            />
                            <span>
                                {visit.word && `${visit.word}: `}
                                {[times(visit), visit.name]
                                    .filter(Boolean)
                                    .join(', ')}
                                {until(visit)}
                            </span>
                        </span>
                        <strong className="block font-semibold">
                            {visit.who}
                        </strong>
                    </VisitLink>
                </li>
            ))}
        </ul>
    );
}

/** The month on a phone: a mark for each schedule of a day. A tap on a day lists them below. */
function PhoneMonth({ calendar }: { calendar: CalendarData }) {
    const { days, visits, windows, is_client: isClient } = calendar;
    // A client reads what is coming instead, until they pick a day.
    const [picked, setPicked] = useState(isClient ? null : calendar.day);
    const day = days.find(({ date }) => date === picked);
    const own = day ? onDay(visits, day.date) : [];

    return (
        <>
            <div className="grid grid-cols-7">
                {days.slice(0, 7).map(({ date, weekday }) => (
                    <p
                        key={date}
                        className="py-2 text-center text-xs text-quiet"
                    >
                        {weekday}
                    </p>
                ))}
                {days.map((day) => {
                    const own = onDay(visits, day.date);
                    // Two rows of two, so a busy day gives its last place to a count.
                    const shown = own.slice(0, own.length > 4 ? 3 : 4);

                    return (
                        <button
                            key={day.date}
                            type="button"
                            aria-pressed={day.date === picked}
                            aria-label={[
                                `${day.weekday} ${day.number}`,
                                day.is_today && 'today',
                                day.holiday,
                                `${own.length || 'no'} ${own.length === 1 ? 'schedule' : 'schedules'}`,
                            ]
                                .filter(Boolean)
                                .join(', ')}
                            onClick={() => setPicked(day.date)}
                            className={cn(
                                'flex min-h-16 min-w-0 flex-col items-center gap-1 border-t border-neutral-200 px-0.5 pt-1 pb-1.5 outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-inset',
                                !day.in_month && 'bg-neutral-50 text-quiet',
                                day.date === picked &&
                                    'rounded-md bg-neutral-100 shadow-[inset_0_0_0_2px_#171717]',
                            )}
                        >
                            <span
                                className={cn(
                                    'grid size-6.5 place-items-center rounded-full font-display text-sm font-semibold',
                                    day.is_today && 'bg-neutral-900 text-white',
                                )}
                            >
                                {day.number}
                            </span>
                            <span
                                aria-hidden={true}
                                className="flex w-8 flex-wrap justify-center gap-[3px]"
                            >
                                {shown.map((visit) => (
                                    <span
                                        key={visit.key}
                                        className={cn(
                                            'h-2.5 w-3.5 rounded-[3px]',
                                            look(visit.kind, visit.state),
                                            visit.state === 'waiting' &&
                                                'border-[1.5px]',
                                        )}
                                    />
                                ))}
                                {own.length > shown.length && (
                                    <span className="w-3.5 text-[10px]/[10px] font-bold">
                                        +{own.length - shown.length}
                                    </span>
                                )}
                            </span>
                        </button>
                    );
                })}
            </div>
            {day && (
                <section
                    aria-live="polite"
                    className="border-t border-neutral-200 p-4"
                >
                    <h3 className="mb-2.5 text-base font-semibold">
                        {day.is_today && 'Today, '}
                        {dayName(day.date, day.is_today ? undefined : 'long')}
                    </h3>
                    {day.holiday && (
                        <p className="mb-2 text-sm text-quiet">
                            Closed, {day.holiday}
                        </p>
                    )}
                    {own.length === 0 && (
                        <p className="text-sm text-quiet">Nothing this day.</p>
                    )}
                    <DayList visits={own} windows={windows} />
                </section>
            )}
        </>
    );
}

/** A client's phone: what comes from today on, each schedule once. */
function Coming({ calendar }: { calendar: CalendarData }) {
    const { coming, today, windows } = calendar;
    const day = new Date(`${today}T00:00:00`);
    day.setDate(day.getDate() + ((7 - day.getDay()) % 7));
    const sunday = day.toLocaleDateString('en-CA');
    const list = coming.filter(
        (visit, index) =>
            coming.findIndex((one) => one.bar === visit.bar) === index,
    );
    const groups: [string, CalendarVisit[]][] = [
        ['Today', list.filter((visit) => visit.day <= today)],
        [
            'This week',
            list.filter((visit) => visit.day > today && visit.day <= sunday),
        ],
        ['Later', list.filter((visit) => visit.day > sunday)],
    ];

    if (list.length === 0) {
        return (
            <p className="border-t border-neutral-200 px-4 py-6 text-sm text-quiet">
                Nothing is coming up.
            </p>
        );
    }

    return (
        <div>
            <h2 className="border-t border-neutral-200 px-4 py-3.5 text-base font-semibold">
                What’s coming
            </h2>
            {groups
                .filter(([, visits]) => visits.length > 0)
                .map(([title, visits]) => (
                    <section
                        key={title}
                        className="border-t border-neutral-200 p-4"
                    >
                        <h3 className="mb-2.5 text-base font-semibold">
                            {title}
                        </h3>
                        <ul className="flex flex-col gap-2">
                            {visits.map((visit) => (
                                <li key={visit.bar}>
                                    <VisitLink
                                        visit={visit}
                                        className={cn(
                                            'block w-full rounded-md px-3 py-2.5 text-sm/[1.4]',
                                            look(visit.kind, visit.state),
                                        )}
                                    >
                                        <span className="block">
                                            {visit.name}
                                        </span>
                                        <strong className="block text-base/[1.4] font-semibold">
                                            {visit.who}
                                        </strong>
                                        <span className="block">
                                            {windows[visit.bar]?.when}
                                        </span>
                                        {visit.word && (
                                            <span className="mt-0.5 flex items-center gap-1.5 font-bold">
                                                <StateIcon
                                                    state={visit.state}
                                                    className="size-3.5"
                                                />
                                                {visit.word}
                                            </span>
                                        )}
                                    </VisitLink>
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
        </div>
    );
}
