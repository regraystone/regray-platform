import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { StaffButton } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import type {
    CalendarData,
    CalendarDay,
    CalendarVisit,
} from '@/types/calendar';

const HOUR = 60;

/** The hours a week always shows, longer when a visit is outside them. */
const FROM = 9;
const TO = 18;

const looks = {
    showroom: 'border-neutral-900 bg-neutral-900 text-neutral-50',
    site: 'border-sky-300 bg-sky-100 text-sky-900',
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
};

const legend: [keyof typeof looks, string][] = [
    ['showroom', 'Showroom visit'],
    ['site', 'Site visit'],
    ['waiting', 'Waiting for an answer'],
    ['another_date', 'Another date asked'],
    ['mark', 'To mark'],
    ['done', 'Done'],
    ['passed', 'Not confirmed in time'],
    ['target', 'Target date'],
];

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

/** Visits and target dates by day, week, two weeks or month. On a phone it is a list. */
export function VisitCalendar({ calendar }: { calendar: CalendarData }) {
    const { view, days, title, today } = calendar;
    const [kind, setKind] = useState<'all' | CalendarVisit['kind']>('all');
    const visits = calendar.visits.filter(
        (visit) => kind === 'all' || visit.kind === kind,
    );
    const go = (data: { view?: string; day?: string }) =>
        router.reload({
            data: { view, day: calendar.day, ...data },
            only: ['calendar'],
        });

    const toggle = <T extends string>(
        label: string,
        options: [T, string][],
        value: T,
        onPick: (value: T) => void,
    ) => (
        <div
            role="group"
            aria-label={label}
            className="flex rounded-md border border-neutral-300"
        >
            {options.map(([name, text]) => (
                <button
                    key={name}
                    type="button"
                    aria-pressed={value === name}
                    onClick={() => onPick(name)}
                    className={cn(
                        'min-h-9 cursor-pointer px-3 text-[13px] font-semibold outline-none first:rounded-l-[5px] last:rounded-r-[5px] focus-visible:ring-2 focus-visible:ring-neutral-950 max-lg:min-h-11',
                        value === name
                            ? 'bg-neutral-900 text-neutral-50'
                            : 'hover:bg-neutral-100',
                    )}
                >
                    {text}
                </button>
            ))}
        </div>
    );

    return (
        <section
            aria-label="Calendar"
            className="min-w-0 rounded-md border border-neutral-200"
        >
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-neutral-200 px-4 py-3 lg:px-5">
                <h2 aria-live="polite" className="text-base font-semibold">
                    {title}
                </h2>
                <div className="flex gap-1">
                    <StaffButton
                        variant="outline"
                        size="tap"
                        aria-label="Earlier"
                        onClick={() => go({ day: calendar.previous })}
                        className="w-11 px-0"
                    >
                        <ChevronLeft aria-hidden={true} className="size-4" />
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
                        <ChevronRight aria-hidden={true} className="size-4" />
                    </StaffButton>
                </div>
                <div className="flex w-full flex-wrap gap-2">
                    {toggle(
                        'View',
                        [
                            ['day', 'Day'],
                            ['week', 'Week'],
                            ['weeks', 'Two weeks'],
                            ['month', 'Month'],
                        ],
                        view,
                        (next) => go({ view: next }),
                    )}
                    {toggle(
                        'Show',
                        [
                            ['all', 'All'],
                            ['showroom', 'Showroom'],
                            ['site', 'Site'],
                            ['target', 'Target date'],
                        ],
                        kind,
                        setKind,
                    )}
                </div>
            </div>

            <div className="hidden lg:block">
                {view === 'month' ? (
                    <MonthGrid
                        days={days}
                        visits={visits}
                        onDay={(day) => go({ view: 'day', day })}
                    />
                ) : view === 'weeks' ? (
                    <InquiryGrid days={days} visits={visits} />
                ) : (
                    <HourGrid days={days} visits={visits} />
                )}
            </div>
            <Agenda days={days} visits={visits} />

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

function HourGrid({
    days,
    visits: all,
}: {
    days: CalendarDay[];
    visits: CalendarVisit[];
}) {
    const visits = all.filter((visit) => visit.kind !== 'target');
    const targets = all.filter((visit) => visit.kind === 'target');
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
            {targets.length > 0 && (
                <div className="grid border-t border-neutral-200" style={grid}>
                    <span />
                    {days.map((day) => (
                        <div
                            key={day.date}
                            className={cn(
                                'flex min-w-0 flex-col gap-1 border-l border-neutral-200 p-[3px]',
                                day.is_today && 'bg-neutral-100',
                            )}
                        >
                            {targets
                                .filter((target) => target.day === day.date)
                                .map((target) => (
                                    <VisitLink
                                        key={target.key}
                                        visit={target}
                                        className={cn(
                                            'block overflow-hidden rounded border px-1.5 py-1 text-xs/[1.3]',
                                            looks.target,
                                        )}
                                    >
                                        <span className="block">
                                            {target.time}
                                        </span>
                                        <strong className="block font-semibold">
                                            {target.client}
                                        </strong>
                                    </VisitLink>
                                ))}
                        </div>
                    ))}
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

/** What a bar says where there is little room. */
const short: Record<CalendarVisit['kind'], string> = {
    showroom: 'Showroom',
    site: 'Site visit',
    target: 'Target',
};

/** Two weeks, with a row for each inquiry. A visit with no inquiry yet goes under its client. */
function InquiryGrid({
    days,
    visits,
}: {
    days: CalendarDay[];
    visits: CalendarVisit[];
}) {
    const rows = new Map<string, CalendarVisit[]>();

    for (const visit of visits) {
        const name = visit.reference ?? visit.client;
        rows.set(name, [...(rows.get(name) ?? []), visit]);
    }

    const grid = {
        gridTemplateColumns: `170px repeat(${days.length}, minmax(0, 1fr))`,
    };
    const shade = (day: CalendarDay) =>
        day.is_today
            ? 'bg-neutral-100'
            : (day.is_sunday || day.holiday) && 'bg-neutral-50';

    return (
        <div className="overflow-x-auto">
            <div className="min-w-[960px]">
                <div className="grid" style={grid}>
                    <span />
                    {days.map((day) => (
                        <p
                            key={day.date}
                            title={day.holiday ?? undefined}
                            className={cn(
                                'border-l border-neutral-200 py-2 text-center text-xs font-semibold text-quiet',
                                shade(day),
                                day.holiday && 'text-rose-700',
                            )}
                        >
                            {day.weekday} {day.number}
                        </p>
                    ))}
                </div>
                {rows.size === 0 && (
                    <p className="border-t border-neutral-200 px-5 py-6 text-sm text-quiet">
                        Nothing in these two weeks.
                    </p>
                )}
                {[...rows].map(([name, own]) => (
                    <div
                        key={name}
                        className="grid min-h-[52px] items-center border-t border-neutral-200"
                        style={grid}
                    >
                        <div className="min-w-0 px-5 py-2">
                            <p className="truncate text-sm font-semibold">
                                {name}
                            </p>
                            <p className="truncate text-[13px] text-quiet">
                                {own[0].reference
                                    ? own[0].client
                                    : 'No inquiry yet'}
                            </p>
                        </div>
                        {days.map((day) => (
                            <div
                                key={day.date}
                                className={cn(
                                    'flex min-w-0 flex-col justify-center gap-1 self-stretch border-l border-neutral-200 px-0.5 py-2',
                                    shade(day),
                                )}
                            >
                                {own
                                    .filter((visit) => visit.day === day.date)
                                    .map((visit) => (
                                        <VisitLink
                                            key={visit.key}
                                            visit={visit}
                                            className={cn(
                                                'block truncate rounded border px-0.5 py-1 text-center text-[11px] font-medium',
                                                looks[look(visit)],
                                            )}
                                        >
                                            {short[visit.kind]}
                                        </VisitLink>
                                    ))}
                            </div>
                        ))}
                    </div>
                ))}
            </div>
        </div>
    );
}

function MonthGrid({
    days,
    visits,
    onDay,
}: {
    days: CalendarDay[];
    visits: CalendarVisit[];
    onDay: (day: string) => void;
}) {
    return (
        <div className="grid grid-cols-7">
            {days.slice(0, 7).map((day) => (
                <p
                    key={day.weekday}
                    className="border-b border-l border-neutral-200 py-2 text-center text-xs text-quiet first:border-l-0"
                >
                    {day.weekday}
                </p>
            ))}
            {days.map((day, index) => {
                const own = visits.filter((visit) => visit.day === day.date);

                return (
                    <div
                        key={day.date}
                        className={cn(
                            'flex min-h-[104px] min-w-0 flex-col gap-1 border-b border-neutral-200 p-1.5',
                            index % 7 !== 0 && 'border-l',
                            index >= days.length - 7 && 'border-b-0',
                            !day.in_month && 'bg-neutral-50 text-quiet',
                            day.is_today && 'bg-neutral-100',
                        )}
                    >
                        <div className="flex items-center justify-between gap-1">
                            <button
                                type="button"
                                aria-label={day.label}
                                onClick={() => onDay(day.date)}
                                className={cn(
                                    'grid size-7 shrink-0 cursor-pointer place-items-center rounded-full text-[13px] outline-none hover:bg-neutral-200 focus-visible:ring-2 focus-visible:ring-neutral-950',
                                    day.is_today &&
                                        'bg-neutral-900 font-bold text-neutral-50 hover:bg-neutral-800',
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
                        {own.slice(0, 3).map((visit) => (
                            <VisitLink
                                key={visit.key}
                                visit={visit}
                                className={cn(
                                    'block truncate rounded border px-1.5 py-0.5 text-[11px]',
                                    looks[look(visit)],
                                )}
                            >
                                {visit.kind === 'target'
                                    ? short.target
                                    : visit.time.replace(/ [AP]M$/, '')}{' '}
                                {visit.client}
                            </VisitLink>
                        ))}
                        {own.length > 3 && (
                            <button
                                type="button"
                                onClick={() => onDay(day.date)}
                                className="cursor-pointer text-left text-[11px] font-semibold underline underline-offset-2"
                            >
                                {own.length - 3} more
                            </button>
                        )}
                    </div>
                );
            })}
        </div>
    );
}

/** The same as a list, for a phone. */
function Agenda({
    days,
    visits,
}: {
    days: CalendarDay[];
    visits: CalendarVisit[];
}) {
    const used = days.filter(
        (day) => day.holiday || visits.some((visit) => visit.day === day.date),
    );

    if (used.length === 0) {
        return (
            <p className="px-4 py-6 text-sm text-quiet lg:hidden">
                Nothing in this time.
            </p>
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
