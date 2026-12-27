import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Pencil } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import {
    ActiveLabel,
    ActiveWindow,
    InstallerForm,
} from '@/components/staff/installer-windows';
import { ViewInquiry } from '@/components/staff/inquiry-menu';
import { ProjectPhoto } from '@/components/staff/project-photo';
import { iconButton } from '@/components/staff/row-actions';
import {
    ActionBar,
    Avatar,
    Badge,
    EmptyRow,
    Panel,
    StaffButton,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { installers } from '@/routes/installation';
import { show as inquiryPage } from '@/routes/installation/inquiries';
import { show } from '@/routes/installation/installers';
import type { InstallerPage, ScheduleBar } from '@/types/installation';

const inquiryCount = (count: number) =>
    count === 1 ? '1 inquiry' : `${count} inquiries`;

const column =
    'contents min-[87.5rem]:flex min-[87.5rem]:min-w-0 min-[87.5rem]:flex-col min-[87.5rem]:gap-6';

/** One installer: when they are free, what they work on and what they did. */
export default function Installer({ installer }: { installer: InstallerPage }) {
    const { id, name, active, schedule, assigned, past, details } = installer;
    const [today, nextFree, openWork, finished] = installer.facts;
    const [opened, setOpened] = useState<'edit' | 'active' | null>(null);
    const close = (open: boolean) => !open && setOpened(null);

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Installers', href: installers() },
                { title: name, href: show(id) },
            ],
        });
    }, [id, name]);

    const edit = (size: 'base' | 'bar') => (
        <StaffButton
            variant="outline"
            size={size}
            onClick={() => setOpened('edit')}
        >
            <Pencil aria-hidden={true} className="size-4" />
            Edit details
        </StaffButton>
    );
    const turn = (className?: string) => (
        <StaffButton
            variant="outline"
            onClick={() => setOpened('active')}
            className={className}
        >
            <ActiveLabel active={active} />
        </StaffButton>
    );

    return (
        <>
            <Head title={name} />
            <Link
                href={installers()}
                className="-mt-3 flex min-h-11 w-fit items-center gap-1.5 text-xs font-bold tracking-[0.08em] uppercase"
            >
                <ChevronLeft aria-hidden={true} className="size-4" />
                <span className="lg:hidden">Installers</span>
                <span className="max-lg:hidden">Back to installers</span>
            </Link>
            <section
                aria-label={name}
                className="grid overflow-hidden rounded-md border border-neutral-200 min-[87.5rem]:grid-cols-[minmax(0,1fr)_340px]"
            >
                <div className="flex min-w-0 flex-col justify-between gap-6 p-5 lg:p-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="flex min-w-0 items-center gap-4">
                            <Avatar
                                name={name}
                                className="size-16 rounded-md bg-neutral-100 font-display text-xl font-semibold text-neutral-950"
                            />
                            <div className="min-w-0">
                                <h1 className="mb-1.5 text-[26px] leading-tight font-bold tracking-[-0.04em] break-words lg:text-[30px]">
                                    {name}
                                </h1>
                                <Badge
                                    label={active ? 'Active' : 'Inactive'}
                                    tone={active ? 'green' : 'slate'}
                                />
                            </div>
                        </div>
                        <div className="flex shrink-0 gap-2 max-lg:hidden">
                            {turn()}
                            {edit('base')}
                        </div>
                    </div>
                    <dl className="grid grid-cols-2 gap-4 border-t border-neutral-200 pt-4 text-sm lg:auto-cols-fr lg:grid-flow-col lg:grid-cols-none">
                        {installer.phone_display && (
                            <Fact
                                label="Cell phone"
                                value={installer.phone_display}
                            />
                        )}
                        <Fact
                            label="Installer since"
                            value={details.added}
                            note={
                                details.added_by &&
                                `Added by ${details.added_by}`
                            }
                        />
                        <Fact {...openWork} />
                        <Fact {...finished} />
                    </dl>
                </div>
                <dl className="grid divide-neutral-600 bg-neutral-900 text-sm text-neutral-50 max-lg:divide-y lg:grid-cols-2 lg:divide-x min-[87.5rem]:grid-cols-1 min-[87.5rem]:divide-x-0 min-[87.5rem]:divide-y">
                    {[today, nextFree].map((fact) => (
                        <div
                            key={fact.label}
                            className="min-w-0 px-5 py-4 lg:px-6"
                        >
                            <dt className="text-[13px] text-neutral-300">
                                {fact.label}
                            </dt>
                            <dd className="mt-1 break-words">
                                <span
                                    className={cn(
                                        'block font-semibold',
                                        fact === today
                                            ? 'font-display text-[22px] leading-tight'
                                            : 'text-base',
                                    )}
                                >
                                    {fact.value}
                                </span>
                                <span className="block text-neutral-300">
                                    {fact.note}
                                </span>
                            </dd>
                        </div>
                    ))}
                </dl>
            </section>

            {/* Beside the sidebar, a month only has room for its holiday names from 1400px. */}
            <div className="grid grid-cols-[minmax(0,1fr)] gap-5 lg:mt-6 lg:gap-6 min-[87.5rem]:grid-cols-[minmax(0,1fr)_340px] min-[87.5rem]:items-start">
                {/* Two columns of their own height. In one column, assigned work comes before past work. */}
                <div className={column}>
                    <Panel
                        boxed
                        title="Schedule"
                        aside={<MonthButtons schedule={schedule} />}
                    >
                        <Month schedule={schedule} />
                        <ul className="divide-y divide-dashed divide-neutral-300 px-5 py-1 lg:hidden">
                            {schedule.list.map((item) => (
                                <li
                                    key={`${item.when} ${item.title}`}
                                    className="flex items-center justify-between gap-3 py-3"
                                >
                                    <TwoLines
                                        title={item.when}
                                        text={item.title}
                                    />
                                    <Badge {...item.badge} />
                                </li>
                            ))}
                        </ul>
                    </Panel>

                    <Panel
                        boxed
                        className="order-3"
                        title="Past work"
                        aside={inquiryCount(past.length)}
                    >
                        {past.length === 0 ? (
                            <EmptyRow>No past work yet.</EmptyRow>
                        ) : (
                            <ul className="divide-y divide-neutral-200">
                                {past.map((work, index) => (
                                    <li
                                        key={index}
                                        className="flex items-center justify-between gap-4 px-5 py-3"
                                    >
                                        <TwoLines
                                            title={work.title}
                                            text={work.text}
                                        />
                                        <Badge {...work.badge} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </div>
                <div className={column}>
                    <Panel
                        boxed
                        className="order-2"
                        title="Assigned work"
                        aside={inquiryCount(assigned.length)}
                        bodyClassName="divide-y divide-neutral-200"
                    >
                        {assigned.length === 0 && (
                            <EmptyRow>No open work.</EmptyRow>
                        )}
                        {assigned.map((work) => (
                            <Work key={work.reference} work={work} />
                        ))}
                    </Panel>

                    <Panel boxed title="Latest changes" className="order-4">
                        {installer.changes.length === 0 ? (
                            <EmptyRow>Nothing yet.</EmptyRow>
                        ) : (
                            <ul className="divide-y divide-neutral-200">
                                {installer.changes.map((change, index) => (
                                    <li key={index} className="px-5 py-3">
                                        <TwoLines {...change} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                    {turn('order-5 min-h-12 lg:hidden')}
                </div>
            </div>

            <ActionBar>{edit('bar')}</ActionBar>

            {opened === 'edit' && (
                <InstallerForm
                    installer={installer}
                    open
                    onOpenChange={close}
                />
            )}
            {opened === 'active' && (
                <ActiveWindow installer={installer} open onOpenChange={close} />
            )}
        </>
    );
}

function Fact({
    label,
    value,
    note,
}: {
    label: string;
    value: string;
    note?: string | null;
}) {
    return (
        <div className="min-w-0 break-words">
            <dt className="text-xs text-quiet">{label}</dt>
            <dd className="mt-0.5">
                <span className="block font-semibold">{value}</span>
                {note && (
                    <span className="block text-[13px] text-quiet">{note}</span>
                )}
            </dd>
        </div>
    );
}

function TwoLines({ title, text }: { title: string; text: string }) {
    return (
        <span className="min-w-0 text-sm">
            <span className="block font-semibold break-words">{title}</span>
            <span className="block text-[13px] break-words text-quiet">
                {text}
            </span>
        </span>
    );
}

/** Moves the calendar a month at a time. A phone lists all open work, so it has no months to move. */
function MonthButtons({ schedule }: { schedule: InstallerPage['schedule'] }) {
    const go = (month: string) =>
        router.reload({ data: { month }, only: ['installer'] });

    return (
        // The margins keep the title row as low as the one beside it.
        <div className="-my-1 -mr-3.5 hidden items-center gap-1 lg:flex">
            <span aria-live="polite" className="mr-1">
                {schedule.title}
            </span>
            <button
                type="button"
                aria-label="Previous month"
                onClick={() => go(schedule.previous)}
                className={cn(iconButton, 'text-neutral-950')}
            >
                <ChevronLeft aria-hidden={true} className="size-4" />
            </button>
            <StaffButton
                variant="outline"
                size="tap"
                onClick={() => go(schedule.this_month)}
            >
                Today
            </StaffButton>
            <button
                type="button"
                aria-label="Next month"
                onClick={() => go(schedule.next)}
                className={cn(iconButton, 'text-neutral-950')}
            >
                <ChevronRight aria-hidden={true} className="size-4" />
            </button>
        </div>
    );
}

const weekdays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

/** A month of days with a bar for each inquiry, on a wide screen. */
function Month({ schedule }: { schedule: InstallerPage['schedule'] }) {
    return (
        <div className="hidden text-xs lg:block">
            <p className="border-b border-neutral-200 px-5 py-2.5 text-[13px]">
                {schedule.note}
            </p>
            <div
                aria-hidden={true}
                className="grid grid-cols-7 border-b border-neutral-200 text-quiet"
            >
                {weekdays.map((weekday) => (
                    <span key={weekday} className="px-2 py-1.5">
                        {weekday}
                    </span>
                ))}
            </div>
            {schedule.weeks.map(({ days, bars }) => (
                <div
                    key={days[0].date}
                    role="group"
                    aria-label={`Week of ${days[0].label}`}
                    // The dates, a row for each lane, then some space.
                    style={{
                        gridTemplateRows: `38px repeat(${Math.max(1, ...bars.map((bar) => bar.lane + 1))}, 44px) 12px`,
                    }}
                    className="grid grid-cols-7 border-b border-neutral-200"
                >
                    {days.map((day, index) => {
                        const note = [day.today && 'Today', day.holiday]
                            .filter(Boolean)
                            .join(', ');

                        return (
                            <div
                                key={day.date}
                                style={{ gridColumn: index + 1 }}
                                className={cn(
                                    'row-[1/-1] flex min-w-0 items-start gap-0.5 border-neutral-200 py-1 pl-1',
                                    index < 6 && 'border-r',
                                    day.off && 'bg-neutral-100',
                                )}
                            >
                                <span className="sr-only">{day.label}</span>
                                <span
                                    aria-hidden={true}
                                    className={cn(
                                        'grid size-6 shrink-0 place-items-center rounded-full text-[13px]',
                                        day.today
                                            ? 'bg-red-700 font-semibold text-white'
                                            : day.in_month
                                              ? 'font-semibold'
                                              : 'text-quiet',
                                    )}
                                >
                                    {day.day}
                                </span>
                                {note && (
                                    <span
                                        title={note}
                                        className={cn(
                                            'mt-[5px] line-clamp-2 min-w-0 leading-[14px] break-words hyphens-auto',
                                            day.today
                                                ? 'font-semibold text-red-700'
                                                : 'text-quiet',
                                        )}
                                    >
                                        {note}
                                    </span>
                                )}
                            </div>
                        );
                    })}
                    {bars.map((bar) => (
                        <Bar key={`${bar.lane} ${bar.start}`} bar={bar} />
                    ))}
                </div>
            ))}
            <div className="flex flex-wrap gap-x-[18px] gap-y-2 px-5 py-3 text-quiet">
                <Legend className="h-3 w-5 rounded-[3px] bg-neutral-900">
                    Dates set
                </Legend>
                <Legend className="h-3 w-5 rounded-[3px] border border-dashed border-amber-800 bg-amber-50">
                    Target only, waiting for dates
                </Legend>
                <Legend className="h-3 w-5 rounded-[3px] bg-neutral-300">
                    Finished
                </Legend>
                <Legend className="h-3 w-5 border border-neutral-200 bg-neutral-100">
                    Sunday or holiday, no work
                </Legend>
                <Legend className="size-3 rounded-full bg-red-700">
                    Today
                </Legend>
            </div>
        </div>
    );
}

const barLooks: Record<ScheduleBar['kind'], string> = {
    set: 'border-neutral-900 bg-neutral-900 text-neutral-50',
    target: 'border-dashed border-amber-800 bg-amber-50 text-amber-800',
    done: 'border-neutral-300 bg-neutral-300 text-neutral-950',
};

const barStates: Record<ScheduleBar['kind'], string> = {
    set: '',
    target: ', waiting for the Project Coordinator to set the dates',
    done: ', finished',
};

/** The most working days in a row, so the text of a bar never crosses a day off. */
function longestRun({ days, off }: ScheduleBar): { at: number; days: number } {
    let longest = { at: 0, days: 0 };
    let at = 0;

    for (const end of [...off.map((day) => day.at), days]) {
        if (end - at > longest.days) {
            longest = { at, days: end - at };
        }

        at = end + 1;
    }

    return longest;
}

function Bar({ bar }: { bar: ScheduleBar }) {
    const { reference, title, label, kind, days, starts, ends } = bar;
    const run = longestRun(bar);

    return (
        <Link
            href={inquiryPage(reference)}
            aria-label={`${reference} ${title}, ${label}${barStates[kind]}`}
            style={{
                gridRow: bar.lane + 2,
                gridColumn: `${bar.start + 1} / span ${days}`,
            }}
            className="group relative flex h-11 min-w-0 items-center outline-none"
        >
            <span
                style={{
                    gridTemplateColumns: `repeat(${days}, minmax(0, 1fr))`,
                }}
                className={cn(
                    'grid h-8 w-full overflow-hidden border-y leading-[30px] group-hover:opacity-90 group-focus-visible:ring-2 group-focus-visible:ring-neutral-950 group-focus-visible:ring-offset-2',
                    barLooks[kind],
                    starts && 'rounded-l-md border-l',
                    ends && 'rounded-r-md border-r',
                )}
            >
                {run.days > 0 && (
                    <span
                        style={{
                            gridColumn: `${run.at + 1} / span ${run.days}`,
                        }}
                        className="row-start-1 truncate px-2"
                    >
                        <strong className="font-semibold">{reference}</strong>
                        {run.days > 1 && ` ${title}`}
                        {run.days > 2 && ` · ${label}`}
                    </span>
                )}
                {bar.off.map((day) => (
                    <span
                        key={day.at}
                        style={{ gridColumn: day.at + 1 }}
                        className="row-start-1 truncate bg-neutral-100 text-center text-quiet"
                    >
                        {day.label}
                    </span>
                ))}
            </span>
        </Link>
    );
}

function Legend({
    className,
    children,
}: {
    className: string;
    children: ReactNode;
}) {
    return (
        <span className="inline-flex items-center gap-1.5">
            <span aria-hidden={true} className={className} />
            {children}
        </span>
    );
}

function Work({ work }: { work: InstallerPage['assigned'][number] }) {
    return (
        <article
            aria-label={`${work.reference}, ${work.title}`}
            className="flex flex-col gap-3.5 px-5 py-[18px] text-sm"
        >
            <div className="flex items-center gap-3">
                <ProjectPhoto src={work.photo} className="size-12" />
                <div className="min-w-0 flex-1">
                    <h3 className="font-sans text-base leading-snug font-semibold break-words">
                        {work.title}
                    </h3>
                    <p className="text-[13px] break-words text-quiet">
                        {work.reference}, for {work.client}
                    </p>
                </div>
                <div className="-mr-3.5 shrink-0">
                    <ViewInquiry
                        reference={work.reference}
                        href={inquiryPage(work.reference)}
                    />
                </div>
            </div>
            <div>
                <Badge {...work.status} />
            </div>
            <dl className="divide-y divide-neutral-100 border-t border-neutral-100">
                {(
                    [
                        ['Dates', work.dates],
                        ['Projects', work.projects],
                        ['Site', work.site ?? '—'],
                        [
                            'Approved quotation',
                            work.quotation?.url ? (
                                <a
                                    href={work.quotation.url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="-my-3 inline-flex min-h-11 items-center text-[13px] underline underline-offset-4"
                                >
                                    {work.quotation.name}
                                </a>
                            ) : (
                                (work.quotation?.name ?? '—')
                            ),
                        ],
                    ] as [string, ReactNode][]
                ).map(([label, value]) => (
                    <div
                        key={label}
                        className="flex justify-between gap-4 py-[7px]"
                    >
                        <dt className="shrink-0 text-quiet">{label}</dt>
                        <dd className="min-w-0 text-right font-semibold break-words">
                            {value}
                        </dd>
                    </div>
                ))}
            </dl>
        </article>
    );
}

Installer.layout = {
    breadcrumbs: [{ title: 'Installers', href: installers() }],
};
