import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { inputClass, StaffButton } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import type {
    CalendarData,
    CalendarDay,
    CalendarOption,
    CalendarView,
    CalendarVisit,
} from '@/types/calendar';

const HOUR = 60;

/** The hours a day or a week always shows, longer when a visit is outside them. */
const FROM = 9;
const TO = 18;

const looks = {
    showroom: 'border-neutral-900 bg-neutral-900 text-neutral-50',
    site: 'border-sky-300 bg-sky-100 text-sky-900',
    delivery: 'border-sky-700 bg-sky-700 text-white',
    project: 'border-neutral-300 bg-neutral-200 text-neutral-900',
    installer: 'border-violet-300 bg-violet-100 text-violet-900',
    waiting: 'border-dashed border-neutral-900 bg-white text-neutral-950',
    another_date: 'border-dashed border-amber-500 bg-amber-50 text-amber-800',
    mark: 'border-amber-500 bg-amber-50 text-amber-800',
    done: 'border-neutral-200 bg-neutral-100 text-neutral-600',
    passed: 'border-dashed border-neutral-300 bg-neutral-50 text-neutral-600',
    target: 'border-green-200 bg-green-50 text-green-700',
};

const look = (visit: CalendarVisit): keyof typeof looks =>
    visit.state === 'confirmed' ? visit.kind : visit.state;

const states: Record<CalendarVisit['state'], string> = {
    waiting: 'waiting for an answer',
    another_date: 'another date asked',
    confirmed: 'confirmed',
    mark: 'to mark',
    done: 'done',
    passed: 'not confirmed in time',
    target: 'asked for by the client',
    project: 'on site or in production',
};

const legend: [keyof typeof looks, string][] = [
    ['showroom', 'Showroom visit'],
    ['site', 'Site visit'],
    ['delivery', 'Delivery'],
    ['project', 'Project'],
    ['installer', 'Installer'],
    ['waiting', 'Waiting for an answer'],
    ['another_date', 'Another date asked'],
    ['mark', 'To mark'],
    ['done', 'Done'],
    ['passed', 'Not confirmed in time'],
    ['target', 'Target date'],
];

const views: [CalendarView, string][] = [
    ['day', 'Day'],
    ['week', 'Week'],
    ['month', 'Month'],
];

const nothing: Record<CalendarView, string> = {
    day: 'Nothing this day.',
    week: 'Nothing this week.',
    month: 'Nothing this month.',
};

/** Shown across the top of a day, without a time of its own. */
const allDay = (visit: CalendarVisit) =>
    visit.kind === 'target' ||
    visit.kind === 'project' ||
    visit.kind === 'installer';

/** Puts visits at the same time beside each other. */
function columns(
    visits: CalendarVisit[],
): Map<string, { at: number; of: number }> {
    const placed = new Map<string, { at: number; of: number }>();
    let group: CalendarVisit[] = [];
    let ends = 0;

    const close = () => {
        const lanes: number[] = [];

        for (const visit of group) {
            const free = lanes.findIndex((until) => until <= visit.start);
            const at = free === -1 ? lanes.length : free;
            lanes[at] = visit.start + visit.minutes;
            placed.set(visit.key, { at, of: 0 });
        }

        for (const visit of group) {
            const place = placed.get(visit.key);

            if (place) {
                place.of = lanes.length;
            }
        }

        group = [];
    };

    for (const visit of visits) {
        if (group.length > 0 && visit.start >= ends) {
            close();
            ends = 0;
        }

        group.push(visit);
        ends = Math.max(ends, visit.start + visit.minutes);
    }

    close();

    return placed;
}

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
function runs(
    days: CalendarDay[],
    visits: CalendarVisit[],
): { runs: Run[]; lanes: number } {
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
    const placed = found.map((run) => {
        const free = lanes.findIndex((until) => until < run.start);
        const lane = free === -1 ? lanes.length : free;
        lanes[lane] = run.start + run.span - 1;

        return { ...run, lane };
    });

    return { runs: placed, lanes: lanes.length };
}

/** A day, a week or a month of visits, work and target dates. On a phone it is a list. */
export function VisitCalendar({ calendar }: { calendar: CalendarData }) {
    const { days, title, today, visits, view } = calendar;
    const go = (data: Record<string, string>) =>
        router.reload({ data, only: ['calendar'] });

    return (
        <section
            aria-label="Calendar"
            className="min-w-0 rounded-md border border-neutral-200"
        >
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-neutral-200 px-4 py-3 lg:px-5">
                <h2 aria-live="polite" className="text-base font-semibold">
                    {title}
                </h2>
                <div className="flex flex-wrap gap-2">
                    <div
                        role="group"
                        aria-label="Show"
                        className="flex rounded-md border border-neutral-300 p-0.5"
                    >
                        {views.map(([name, label]) => (
                            <button
                                key={name}
                                type="button"
                                aria-pressed={view === name}
                                onClick={() => go({ view: name })}
                                className={cn(
                                    'min-h-10 rounded px-3 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-neutral-950',
                                    view === name
                                        ? 'bg-neutral-900 text-white'
                                        : 'hover:bg-neutral-100',
                                )}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                    <div className="flex gap-1">
                        <StaffButton
                            variant="outline"
                            size="tap"
                            aria-label="Earlier"
                            onClick={() => go({ day: calendar.previous })}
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
                            onClick={() => go({ day: today })}
                        >
                            Today
                        </StaffButton>
                        <StaffButton
                            variant="outline"
                            size="tap"
                            aria-label="Later"
                            onClick={() => go({ day: calendar.next })}
                            className="w-11 px-0"
                        >
                            <ChevronRight
                                aria-hidden={true}
                                className="size-4"
                            />
                        </StaffButton>
                    </div>
                </div>
            </div>

            <Filters calendar={calendar} go={go} />

            <div className="hidden lg:block">
                {view === 'month' ? (
                    <MonthGrid
                        days={days}
                        visits={visits}
                        open={(day) => go({ view: 'day', day })}
                    />
                ) : (
                    <HourGrid days={days} visits={visits} />
                )}
            </div>
            <Agenda days={days} visits={visits} empty={nothing[view]} />

            <ul className="flex flex-wrap gap-x-5 gap-y-2 border-t border-neutral-200 px-4 py-3.5 text-[13px] max-lg:hidden lg:px-5">
                {legend.map(([name, label]) => (
                    <li key={name} className="flex items-center gap-2">
                        <span
                            aria-hidden={true}
                            className={cn(
                                'size-4 rounded border',
                                name === 'waiting' && 'border-2',
                                looks[name],
                            )}
                        />
                        {label}
                    </li>
                ))}
            </ul>
        </section>
    );
}

const filterNames: [
    keyof CalendarData['chosen'],
    keyof CalendarData['filters'],
    string,
    string,
][] = [
    ['installer', 'installers', 'Installer', 'Every installer'],
    ['coordinator', 'coordinators', 'Scheduled by', 'Every coordinator'],
    ['status', 'statuses', 'Status', 'Every status'],
];

/** Narrows the calendar to one installer, coordinator or inquiry status. */
function Filters({
    calendar,
    go,
}: {
    calendar: CalendarData;
    go: (data: Record<string, string>) => void;
}) {
    const offered = filterNames.filter(
        ([, list]) => calendar.filters[list].length > 0,
    );
    const any = offered.some(([name]) => calendar.chosen[name] !== '');

    if (offered.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-end gap-3 border-b border-neutral-200 px-4 py-3 lg:px-5">
            {offered.map(([name, list, label, every]) => (
                <label
                    key={name}
                    className="flex w-full flex-col gap-1 text-[13px] font-medium sm:w-52"
                >
                    {label}
                    <select
                        value={calendar.chosen[name]}
                        onChange={(event) => go({ [name]: event.target.value })}
                        className={inputClass}
                    >
                        <option value="">{every}</option>
                        {calendar.filters[list].map(
                            (option: CalendarOption) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ),
                        )}
                    </select>
                </label>
            ))}
            {any && (
                <StaffButton
                    variant="outline"
                    size="tap"
                    onClick={() =>
                        go({ installer: '', coordinator: '', status: '' })
                    }
                >
                    Clear filters
                </StaffButton>
            )}
        </div>
    );
}

function VisitLink({
    visit,
    className,
    style,
    children,
}: {
    visit: CalendarVisit;
    className: string;
    style?: React.CSSProperties;
    children: React.ReactNode;
}) {
    const label = `${visit.time}, ${visit.client}, ${visit.note}, ${states[visit.state]}${visit.with ? `, with ${visit.with}` : ''}`;

    return visit.url ? (
        <Link
            href={visit.url}
            aria-label={label}
            title={label}
            preserveScroll
            className={cn(
                'outline-none hover:opacity-90 focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-1',
                className,
            )}
            style={style}
        >
            {children}
        </Link>
    ) : (
        <div
            role="img"
            aria-label={label}
            title={label}
            className={className}
            style={style}
        >
            {children}
        </div>
    );
}

/** Bars across the days: projects and installers over several days, and single days. */
function Lanes({
    days,
    visits,
    className,
}: {
    days: CalendarDay[];
    visits: CalendarVisit[];
    className?: string;
}) {
    const placed = runs(days, visits);

    return (
        <div
            className={cn('grid gap-y-1 py-[3px]', className)}
            style={{
                gridTemplateColumns: `repeat(${days.length}, minmax(0, 1fr))`,
                gridTemplateRows: `repeat(${Math.max(1, placed.lanes)}, auto)`,
            }}
        >
            {days.map((day, index) => (
                <span
                    key={day.date}
                    aria-hidden={true}
                    className={cn(
                        'border-l border-neutral-200',
                        day.is_today && 'bg-neutral-100',
                    )}
                    style={{
                        gridColumn: index + 1,
                        gridRow: `1 / span ${Math.max(1, placed.lanes)}`,
                        margin: '-3px 0',
                    }}
                />
            ))}
            {placed.runs.map((run) => (
                <VisitLink
                    key={run.visit.key}
                    visit={run.visit}
                    className={cn(
                        'relative mx-[3px] block min-w-0 overflow-hidden rounded border px-1.5 py-1 text-xs/[1.3]',
                        run.visit.state === 'waiting' && 'border-2',
                        looks[look(run.visit)],
                    )}
                    style={{
                        gridColumn: `${run.start + 1} / span ${run.span}`,
                        gridRow: run.lane + 1,
                    }}
                >
                    <span className="block truncate">
                        {allDay(run.visit)
                            ? run.visit.time
                            : run.visit.time.replace(/ [AP]M$/, '')}
                    </span>
                    <strong className="block truncate font-semibold">
                        {run.visit.client}
                    </strong>
                </VisitLink>
            ))}
        </div>
    );
}

function HourGrid({
    days,
    visits: all,
}: {
    days: CalendarDay[];
    visits: CalendarVisit[];
}) {
    const visits = all.filter((visit) => !allDay(visit));
    const bars = all.filter(allDay);
    const from = Math.min(
        FROM,
        ...visits.map((visit) => Math.floor(visit.start / 60)),
    );
    const to = Math.max(
        TO,
        ...visits.map((visit) => Math.ceil((visit.start + visit.minutes) / 60)),
    );
    const hours = Array.from({ length: to - from }, (_, index) => from + index);
    const grid = {
        gridTemplateColumns: `52px repeat(${days.length}, minmax(0, 1fr))`,
    };

    return (
        <div>
            <div className="grid" style={grid}>
                <span />
                {days.map((day) => (
                    <div
                        key={day.date}
                        className={cn(
                            'border-l border-neutral-200 py-2.5 text-center',
                            day.is_today && 'bg-neutral-100',
                        )}
                    >
                        <p className="text-xs text-quiet">{day.weekday}</p>
                        <p className="font-display text-lg font-semibold">
                            {day.number}
                        </p>
                        {day.holiday && (
                            <p
                                title={day.holiday}
                                className="truncate px-1 text-[11px] font-semibold text-rose-700"
                            >
                                {day.holiday}
                            </p>
                        )}
                    </div>
                ))}
            </div>
            {bars.length > 0 && (
                <div className="grid grid-cols-[52px_1fr] border-t border-neutral-200">
                    <span />
                    <Lanes days={days} visits={bars} />
                </div>
            )}
            <div
                className="grid border-t-2 border-neutral-200"
                style={{ ...grid, height: hours.length * HOUR }}
            >
                <div aria-hidden={true}>
                    {hours.map((hour) => (
                        <p
                            key={hour}
                            className="pt-1 pr-2 text-right text-xs whitespace-nowrap text-quiet"
                            style={{ height: HOUR }}
                        >
                            {hour % 12 || 12} {hour < 12 ? 'AM' : 'PM'}
                        </p>
                    ))}
                </div>
                {days.map((day) => {
                    const own = visits.filter(
                        (visit) => visit.day === day.date,
                    );
                    const places = columns(own);

                    return (
                        <div
                            key={day.date}
                            className={cn(
                                'relative border-l border-neutral-200',
                                day.is_today && 'bg-neutral-100',
                            )}
                        >
                            {hours.map((hour) => (
                                <div
                                    key={hour}
                                    aria-hidden={true}
                                    className="border-b border-neutral-200"
                                    style={{ height: HOUR }}
                                />
                            ))}
                            {own.map((visit) => {
                                const place = places.get(visit.key) ?? {
                                    at: 0,
                                    of: 1,
                                };
                                const width = 100 / place.of;

                                return (
                                    <VisitLink
                                        key={visit.key}
                                        visit={visit}
                                        className={cn(
                                            'absolute block overflow-hidden rounded border px-1.5 py-1 text-xs/[1.3]',
                                            visit.state === 'waiting' &&
                                                'border-2',
                                            looks[look(visit)],
                                        )}
                                        style={{
                                            top:
                                                ((visit.start - from * 60) *
                                                    HOUR) /
                                                    60 +
                                                2,
                                            height: Math.max(
                                                24,
                                                (visit.minutes * HOUR) / 60 - 4,
                                            ),
                                            left: `calc(${place.at * width}% + 3px)`,
                                            width: `calc(${width}% - 6px)`,
                                        }}
                                    >
                                        <span className="block">
                                            {visit.time.replace(/ [AP]M$/, '')}
                                        </span>
                                        <strong className="block font-semibold">
                                            {visit.client}
                                        </strong>
                                    </VisitLink>
                                );
                            })}
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

/** A month as weeks, each with its bars. A day's number opens that day. */
function MonthGrid({
    days,
    visits,
    open,
}: {
    days: CalendarDay[];
    visits: CalendarVisit[];
    open: (day: string) => void;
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
                                    'flex min-w-0 items-center gap-1.5 border-l border-neutral-200 px-1.5 pt-1.5',
                                    day.is_today && 'bg-neutral-100',
                                )}
                            >
                                <button
                                    type="button"
                                    onClick={() => open(day.date)}
                                    aria-label={`Open ${day.weekday} ${day.number}`}
                                    className={cn(
                                        'grid size-8 shrink-0 place-items-center rounded-full font-display text-sm font-semibold outline-none hover:bg-neutral-200 focus-visible:ring-2 focus-visible:ring-neutral-950',
                                        !day.in_month && 'text-quiet',
                                        day.is_today &&
                                            'bg-neutral-900 text-white hover:bg-neutral-800',
                                    )}
                                >
                                    {day.number}
                                </button>
                                {day.holiday && (
                                    <span
                                        title={day.holiday}
                                        className="truncate text-[11px] font-semibold text-rose-700"
                                    >
                                        {day.holiday}
                                    </span>
                                )}
                            </div>
                        ))}
                    </div>
                    <Lanes
                        days={week}
                        visits={visits.filter((visit) =>
                            week.some((day) => day.date === visit.day),
                        )}
                        className="min-h-[72px]"
                    />
                </div>
            ))}
        </div>
    );
}

/** The same as a list, for a phone. */
function Agenda({
    days,
    visits,
    empty,
}: {
    days: CalendarDay[];
    visits: CalendarVisit[];
    empty: string;
}) {
    const used = days.filter(
        (day) => day.holiday || visits.some((visit) => visit.day === day.date),
    );

    if (used.length === 0) {
        return (
            <p className="px-4 py-6 text-sm text-quiet lg:hidden">{empty}</p>
        );
    }

    return (
        <ol className="divide-y divide-neutral-200 lg:hidden">
            {used.map((day) => (
                <li key={day.date} className="flex gap-4 px-4 py-3.5">
                    <div className="w-9 shrink-0 text-center">
                        <p className="text-[13px] text-quiet">{day.weekday}</p>
                        <p className="font-display text-xl font-semibold">
                            {day.number}
                        </p>
                    </div>
                    <div className="flex min-w-0 flex-1 flex-col gap-2">
                        {day.holiday && (
                            <p className="text-[13px] font-semibold text-rose-700">
                                Closed, {day.holiday}
                            </p>
                        )}
                        {visits
                            .filter((visit) => visit.day === day.date)
                            .map((visit) => (
                                <VisitLink
                                    key={visit.key}
                                    visit={visit}
                                    className="flex min-h-11 items-center gap-3 rounded-md"
                                >
                                    <span
                                        className={cn(
                                            'size-3.5 shrink-0 rounded border',
                                            visit.state === 'waiting' &&
                                                'border-2',
                                            looks[look(visit)],
                                        )}
                                    />
                                    <span className="min-w-0">
                                        <span className="block font-semibold">
                                            {visit.time}, {visit.client}
                                        </span>
                                        <span className="block text-[13px] text-quiet">
                                            {visit.note}, {states[visit.state]}
                                        </span>
                                    </span>
                                </VisitLink>
                            ))}
                    </div>
                </li>
            ))}
        </ol>
    );
}
