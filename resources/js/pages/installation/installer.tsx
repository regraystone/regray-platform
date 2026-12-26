import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Pencil } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { Rows } from '@/components/staff/decision-parts';
import {
    ActiveLabel,
    ActiveWindow,
    InstallerForm,
} from '@/components/staff/installer-windows';
import { ViewInquiry } from '@/components/staff/inquiry-menu';
import { ProjectPhoto } from '@/components/staff/project-photo';
import {
    ActionBar,
    Badge,
    EmptyRow,
    PageHead,
    Panel,
    StaffButton,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { installers } from '@/routes/installation';
import { show as inquiryPage } from '@/routes/installation/inquiries';
import { show } from '@/routes/installation/installers';
import type { InstallerPage } from '@/types/installation';

const inquiryCount = (count: number) =>
    count === 1 ? '1 inquiry' : `${count} inquiries`;

/** One installer: when they are free, what they work on and what they did. */
export default function Installer({ installer }: { installer: InstallerPage }) {
    const { id, name, active, schedule, assigned, past, details } = installer;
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
            <PageHead
                title={name}
                plain
                badge={
                    <Badge
                        label={active ? 'Active' : 'Inactive'}
                        tone={active ? 'green' : 'slate'}
                    />
                }
                action={
                    <div className="flex gap-2">
                        {turn()}
                        {edit('base')}
                    </div>
                }
            >
                {installer.phone_display && `${installer.phone_display}. `}
                Installer since {installer.since}.
            </PageHead>

            <dl className="my-4 grid grid-cols-2 gap-px overflow-hidden rounded-md border border-neutral-200 bg-neutral-200 lg:mt-0 lg:mb-6 lg:grid-cols-4">
                {installer.facts.map((fact) => (
                    <div
                        key={fact.label}
                        className="min-w-0 bg-white px-3.5 py-3 lg:px-5 lg:py-3.5"
                    >
                        <dt className="text-xs text-quiet">{fact.label}</dt>
                        <dd className="mt-0.5">
                            <span className="block text-base leading-snug font-bold break-words lg:text-lg">
                                {fact.value}
                            </span>
                            <span className="mt-0.5 block text-[13px] text-quiet">
                                {fact.note}
                            </span>
                        </dd>
                    </div>
                ))}
            </dl>

            <div className="flex flex-col gap-5 max-lg:pb-24 lg:grid lg:grid-cols-[minmax(0,1fr)_320px] lg:items-start lg:gap-6">
                <div className="flex min-w-0 flex-col gap-5 lg:gap-6">
                    <Panel
                        boxed
                        title="Schedule"
                        aside={<ScheduleWeeks schedule={schedule} />}
                    >
                        <ScheduleBars schedule={schedule} />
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

                    <Panel
                        boxed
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

                <div className="flex min-w-0 flex-col gap-5 lg:gap-6">
                    <Panel boxed title="Details" bodyClassName="px-5 py-2">
                        <Rows
                            rows={(
                                [
                                    ['Cell phone', installer.phone_display],
                                    ['Status', active ? 'Active' : 'Inactive'],
                                    ['Added', details.added],
                                    ['Added by', details.added_by],
                                ] as [string, string | null][]
                            ).filter(
                                (row): row is [string, string] => !!row[1],
                            )}
                        />
                    </Panel>
                    <Panel
                        boxed
                        title="Latest changes"
                        bodyClassName="px-5 pt-2 pb-3"
                    >
                        <ul className="divide-y divide-dashed divide-neutral-300">
                            {installer.changes.map((change, index) => (
                                <li key={index} className="py-2">
                                    <TwoLines {...change} />
                                </li>
                            ))}
                        </ul>
                        {installer.changes.length === 0 && (
                            <p className="py-2 text-sm text-quiet">
                                Nothing yet.
                            </p>
                        )}
                    </Panel>
                    {turn('min-h-12 lg:hidden')}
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

/** Moves the bars a week at a time. A phone lists all open work, so it has no weeks to move. */
function ScheduleWeeks({ schedule }: { schedule: InstallerPage['schedule'] }) {
    const go = (week: string) =>
        router.reload({ data: { week }, only: ['installer'] });

    return (
        <div className="hidden items-center gap-1 lg:flex">
            <span aria-live="polite" className="mr-2">
                {schedule.title}
            </span>
            <StaffButton
                variant="outline"
                size="tap"
                aria-label="Previous week"
                onClick={() => go(schedule.previous)}
                className="w-11 px-0"
            >
                <ChevronLeft aria-hidden={true} className="size-4" />
            </StaffButton>
            <StaffButton
                variant="outline"
                size="tap"
                onClick={() => go(schedule.this_week)}
            >
                This week
            </StaffButton>
            <StaffButton
                variant="outline"
                size="tap"
                aria-label="Next week"
                onClick={() => go(schedule.next)}
                className="w-11 px-0"
            >
                <ChevronRight aria-hidden={true} className="size-4" />
            </StaffButton>
        </div>
    );
}

/** A bar for each inquiry across the weeks, on a wide screen. */
function ScheduleBars({ schedule }: { schedule: InstallerPage['schedule'] }) {
    const { weeks, today, rows } = schedule;
    const nameClass = 'w-[170px] shrink-0 pr-2 pl-5';

    return (
        <div className="hidden text-sm lg:block">
            <div className="flex text-xs text-quiet">
                <span className={cn(nameClass, 'py-2.5')}>Week of</span>
                {weeks.map((week) => (
                    <span
                        key={week}
                        className="flex-1 border-l border-neutral-200 py-2.5 pl-2"
                    >
                        {week}
                    </span>
                ))}
            </div>
            {rows.length === 0 && (
                <div className="border-t border-neutral-200">
                    <EmptyRow>Nothing booked in these weeks.</EmptyRow>
                </div>
            )}
            {rows.map((row) => (
                <div
                    key={row.reference}
                    className="flex border-t border-neutral-200"
                >
                    <div className={cn(nameClass, 'py-3')}>
                        <Link
                            href={inquiryPage(row.reference)}
                            className="font-semibold hover:underline"
                        >
                            {row.reference}
                        </Link>
                        <span className="block text-[13px] break-words text-quiet">
                            {row.title}
                        </span>
                    </div>
                    <div className="relative min-w-0 flex-1">
                        <div
                            aria-hidden={true}
                            className="absolute inset-0 flex"
                        >
                            {weeks.map((week) => (
                                <span
                                    key={week}
                                    className="flex-1 border-l border-neutral-100"
                                />
                            ))}
                        </div>
                        <Bar row={row} />
                        {today !== null && (
                            <span
                                aria-hidden={true}
                                style={{ left: `${today}%` }}
                                className="absolute inset-y-0 w-0.5 bg-red-700"
                            />
                        )}
                    </div>
                </div>
            ))}
            <div className="flex flex-wrap gap-x-5 gap-y-1.5 border-t border-neutral-200 px-5 py-3 text-[13px] text-quiet">
                <Legend className="h-3.5 w-0.5 bg-red-700">Today</Legend>
                <Legend className="h-3 w-[18px] rounded-[3px] bg-neutral-900">
                    Dates set
                </Legend>
                <Legend className="h-3 w-[18px] rounded-[3px] bg-neutral-300">
                    Finished
                </Legend>
                <Legend className="h-3 w-[18px] rounded-[3px] border border-dashed border-amber-800 bg-amber-50">
                    Waiting for the Project Coordinator to set the dates
                </Legend>
            </div>
        </div>
    );
}

function Bar({ row }: { row: InstallerPage['schedule']['rows'][number] }) {
    const { left, width, set, done, label } = row;

    if (left === null || width === null) {
        return (
            <span className="absolute inset-y-0 right-5 flex items-center text-[13px] text-quiet">
                {label}, not in these weeks
            </span>
        );
    }

    // A short bar has its dates beside it.
    const isShort = width < 20;
    const isLate = left > 50;

    return (
        <>
            <span
                style={{ left: `${left}%`, width: `${width}%` }}
                className={cn(
                    'absolute top-1/2 flex h-[34px] -translate-y-1/2 items-center justify-center rounded-md text-[13px] font-semibold whitespace-nowrap',
                    done
                        ? 'bg-neutral-300 text-neutral-900'
                        : set
                          ? 'bg-neutral-900 text-neutral-50'
                          : 'border border-dashed border-amber-800 bg-amber-50 text-amber-800',
                )}
            >
                {!isShort && label}
            </span>
            {isShort && (
                <span
                    style={
                        isLate
                            ? { right: `${100 - left}%` }
                            : { left: `${left + width}%` }
                    }
                    className="absolute top-1/2 -translate-y-1/2 px-2 text-[13px] font-semibold whitespace-nowrap"
                >
                    {label}
                </span>
            )}
        </>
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
        <span className="inline-flex items-center gap-2">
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
            <div className="flex flex-wrap items-center gap-3">
                <ProjectPhoto src={work.photo} className="size-12" />
                <div className="min-w-0 flex-[1_1_180px]">
                    <h3 className="font-sans text-base font-semibold break-words">
                        {work.title}
                    </h3>
                    <p className="text-[13px] text-quiet">
                        {work.reference}, for {work.client}
                    </p>
                </div>
                <Badge {...work.status} />
                <ViewInquiry
                    reference={work.reference}
                    href={inquiryPage(work.reference)}
                />
            </div>
            <dl className="grid grid-cols-2 gap-x-4 gap-y-3 lg:grid-cols-4">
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
                                    className="inline-flex min-h-6 items-center text-[13px] underline underline-offset-4"
                                >
                                    {work.quotation.name}
                                </a>
                            ) : (
                                (work.quotation?.name ?? '—')
                            ),
                        ],
                    ] as [string, ReactNode][]
                ).map(([label, value]) => (
                    <div key={label} className="min-w-0">
                        <dt className="text-xs text-quiet">{label}</dt>
                        <dd className="font-semibold break-words">{value}</dd>
                    </div>
                ))}
            </dl>
        </article>
    );
}

Installer.layout = {
    breadcrumbs: [{ title: 'Installers', href: installers() }],
};
