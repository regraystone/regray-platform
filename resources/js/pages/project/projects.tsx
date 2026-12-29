import { Head, Link, router, setLayoutProps, usePage } from '@inertiajs/react';
import { FileText, MapPin, TriangleAlert } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import {
    decisionBox,
    decisionGrid,
    decisionSide,
    NextInLine,
    NextWaiting,
    Rows,
    WaitingCount,
    WaitingQueue,
} from '@/components/staff/decision-parts';
import {
    AskInstallerDialog,
    CompleteDialog,
    FinishDialog,
    StartDialog,
    StatusDialog,
    UndoDialog,
} from '@/components/staff/project/action-dialogs';
import { DatesDialog } from '@/components/staff/project/dates-dialog';
import { planOf } from '@/components/staff/project/plan';
import { Timeline } from '@/components/staff/project/timeline';
import { ProjectPhoto } from '@/components/staff/project-photo';
import {
    ActionBar,
    Badge,
    EmptyRow,
    labelClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { daysBetween, range, toDate } from '@/lib/working-days';
import { projects as projectsPage } from '@/routes/project';
import { show } from '@/routes/project/projects';
import type { WaitingItem } from '@/types/marketing';
import type {
    Booking,
    ProgressProject,
    ProjectOrder,
    ScheduleVersion,
} from '@/types/project';

type Props = {
    waiting: WaitingItem[];
    with_client: WaitingItem[];
    order: ProjectOrder | null;
    inquiry_url: string | null;
};

/** The orders from their dates to the finished work, one at a time. */
export default function Projects({
    waiting,
    with_client,
    order,
    inquiry_url,
}: Props) {
    const reference = order?.schedule.reference;
    const url = reference ? show(reference).url : undefined;

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Projects', href: projectsPage() },
                ...(reference && url ? [{ title: reference, href: url }] : []),
            ],
        });
    }, [reference, url]);

    // The two lists stay in view together, and share the height.
    const shared = cn(
        'xl:static',
        waiting.length > 0 &&
            with_client.length > 0 &&
            'xl:[--room:calc((100dvh-20.5rem)/2)]',
    );

    return (
        <>
            <Head title={reference ? `Project ${reference}` : 'Projects'} />
            <PageHead
                title="Projects"
                badge={<WaitingCount count={waiting.length} />}
                action={
                    <div className="flex items-center gap-3">
                        {with_client.some((item) => item.url === url) && (
                            <span className="text-sm text-quiet max-lg:hidden">
                                With the client
                            </span>
                        )}
                        <NextWaiting
                            items={waiting}
                            url={url}
                            label="Next order"
                        />
                    </div>
                }
                keepAction
            >
                <span className="max-lg:hidden">
                    Set the dates, then follow each project until it is
                    finished. An order appears here once every material is
                    released.
                </span>
            </PageHead>

            {order && inquiry_url ? (
                <div className={decisionGrid}>
                    <div className="hidden min-w-0 lg:col-span-2 lg:flex lg:flex-col lg:gap-6 xl:sticky xl:top-22 xl:col-span-1">
                        {waiting.length > 0 && (
                            <WaitingQueue
                                items={waiting}
                                url={url}
                                className={shared}
                            />
                        )}
                        {with_client.length > 0 && (
                            <WaitingQueue
                                items={with_client}
                                url={url}
                                title="With the client"
                                tone="slate"
                                className={shared}
                            />
                        )}
                    </div>
                    <Order
                        key={reference}
                        order={order}
                        inquiry_url={inquiry_url}
                    />
                </div>
            ) : (
                <div className="rounded-md border border-neutral-200">
                    <EmptyRow>
                        Nothing waits for you. An order shows here once Supply
                        releases its last material.
                    </EmptyRow>
                </div>
            )}

            <NextInLine items={[...waiting, ...with_client]} url={url} />
            {/* Keeps the end of the page clear of the two buttons on a phone. */}
            {order && <div className="h-8 shrink-0 lg:hidden" />}
        </>
    );
}

/** The window that is open. */
type Opened =
    | 'dates'
    /** By itself, after the order was marked Delayed. */
    | 'new_dates'
    | 'status'
    | 'complete'
    | { start: ProgressProject }
    | { finish: ProgressProject }
    | { undo: ProgressProject };

/** One order: its projects, dates and site, and what to do next. */
function Order({
    order,
    inquiry_url,
}: {
    order: ProjectOrder;
    inquiry_url: string;
}) {
    const { stage, schedule, progress, timeline } = order;
    const { reference, installer, site } = schedule;
    const canChange = schedule.locked === null && stage !== 'closed';
    // Nothing is left to move once every project is finished.
    const canMove =
        canChange &&
        schedule.projects.some((project) => project.settled === null);
    // The calendar links to an overdue order with this window open.
    const page = usePage().url;
    const isLinked = new URLSearchParams(page.split('?')[1]).has('dates');
    const [opened, setOpened] = useState<Opened | null>(
        isLinked && canMove ? 'dates' : null,
    );
    // Opens over the window with the dates, which keeps what was typed.
    const [asking, setAsking] = useState<Booking | null>(null);
    const close = () => {
        setOpened(null);

        // Or the window opens again when the page is loaded again.
        if (isLinked) {
            router.replace({
                url: page.split('?')[0],
                preserveScroll: true,
                preserveState: true,
            });
        }
    };
    const count = progress.projects.length;
    const finished = count - progress.left;
    const plan = planOf(schedule, schedule.form);
    // The other orders the installer is on matter until this one has its dates.
    const bookings =
        plan.clashes.length > 0
            ? plan.clashes
            : stage === 'schedule'
              ? schedule.bookings
              : [];

    return (
        <>
            <div className="flex min-w-0 flex-col gap-5 max-lg:contents">
                <div className="flex min-w-0 flex-col gap-5 max-lg:order-1">
                    <section
                        aria-labelledby="order-title"
                        className="flex items-start justify-between gap-4 border-b border-neutral-200 pb-5"
                    >
                        <div className="min-w-0">
                            <Badge {...order.badge} />
                            <h2
                                id="order-title"
                                className="mt-2.5 text-xl leading-tight font-bold tracking-[-0.03em] break-words lg:text-[22px]"
                            >
                                {reference}, {schedule.title}
                            </h2>
                            <p className="mt-0.5 text-sm text-quiet">
                                {order.line}
                            </p>
                        </div>
                        <Link
                            href={inquiry_url}
                            aria-label="View inquiry"
                            className={staffButton({
                                variant: 'outline',
                                size: 'tap',
                                className: 'shrink-0',
                            })}
                        >
                            <FileText aria-hidden={true} className="size-4" />
                            Inquiry
                        </Link>
                    </section>

                    {order.note && (
                        <Note tone="rose">
                            <strong>{order.note.title}:</strong>{' '}
                            {order.note.text}
                        </Note>
                    )}
                    {canChange && progress.unpaid && (
                        <Note>{progress.unpaid}</Note>
                    )}
                    {/* The unpaid part can be what blocks it, and so can the materials below. */}
                    {canChange &&
                        progress.blocked &&
                        progress.blocked !== progress.unpaid && (
                            <Note>{progress.blocked}</Note>
                        )}
                    {canChange &&
                        !progress.blocked &&
                        schedule.outstanding.length > 0 && (
                            <Note>
                                Not everything is released yet:{' '}
                                {schedule.outstanding.join(', ')}. Set the{' '}
                                {schedule.pickup ? 'pickup' : 'delivery'} after
                                it arrives.
                            </Note>
                        )}
                    {/* Changed dates are with the client, or came back. The note may say it already. */}
                    {stage === 'work' &&
                        progress.state.tone !== 'green' &&
                        !(
                            order.note &&
                            progress.state.text.includes(order.note.text)
                        ) && (
                            <Note tone={progress.state.tone}>
                                <strong>{progress.state.label}.</strong>{' '}
                                {progress.state.text}
                            </Note>
                        )}
                </div>

                <div className="flex min-w-0 flex-col gap-5 max-lg:order-3">
                    <Panel
                        boxed
                        title="Projects"
                        aside={`${finished} of ${count} finished`}
                    >
                        <ul className="divide-y divide-neutral-200">
                            {progress.projects.map((project) => (
                                <ProjectItem
                                    key={project.id}
                                    project={project}
                                    onStart={() =>
                                        setOpened({ start: project })
                                    }
                                    onFinish={() =>
                                        setOpened({ finish: project })
                                    }
                                    onUndo={() => setOpened({ undo: project })}
                                />
                            ))}
                        </ul>
                    </Panel>

                    {timeline && (
                        <Timeline
                            timeline={timeline}
                            pickup={schedule.pickup}
                        />
                    )}

                    {installer &&
                        canChange &&
                        (stage === 'schedule' ||
                            plan.clashes.length > 0 ||
                            installer.change_asked) && (
                            <Panel boxed title="Installer">
                                <div className="flex flex-wrap items-center justify-between gap-x-3.5 gap-y-2 px-5 py-3.5 text-sm">
                                    <div className="min-w-0 flex-[1_1_170px]">
                                        <p className="font-semibold break-words">
                                            {installer.name}
                                        </p>
                                        <div className="text-[13px] text-quiet">
                                            {bookings.map((one) => (
                                                <p
                                                    key={`${one.reference}-${one.from}`}
                                                    className={cn(
                                                        plan.clashes.length >
                                                            0 &&
                                                            'text-rose-700',
                                                    )}
                                                >
                                                    Booked on {one.reference},{' '}
                                                    {range(one.from, one.to)}
                                                </p>
                                            ))}
                                            {bookings.length === 0 && (
                                                <p>
                                                    {installer.phone ??
                                                        'Nothing else booked'}
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                    {plan.clashes.length > 0 &&
                                        !installer.change_asked && (
                                            <StaffButton
                                                size="tap"
                                                variant="outline"
                                                onClick={() =>
                                                    setAsking(plan.clashes[0])
                                                }
                                            >
                                                Ask for another
                                            </StaffButton>
                                        )}
                                </div>
                                {installer.change_asked && (
                                    <p className="border-t border-neutral-200 px-5 py-2.5 text-[13px] break-words text-quiet">
                                        <strong className="text-neutral-950">
                                            Asked for another installer.
                                        </strong>{' '}
                                        {installer.change_asked}
                                    </p>
                                )}
                            </Panel>
                        )}

                    {schedule.versions.length > 0 && (
                        <Panel boxed title="Versions sent">
                            <ol className="divide-y divide-neutral-200">
                                {schedule.versions.map((version) => (
                                    <Version
                                        key={version.name}
                                        version={version}
                                        pickup={schedule.pickup}
                                    />
                                ))}
                            </ol>
                        </Panel>
                    )}
                </div>
            </div>

            <div
                className={cn(
                    decisionSide,
                    'flex min-w-0 flex-col gap-5 max-lg:contents lg:-m-px lg:p-px',
                )}
            >
                <NextStep
                    order={order}
                    canChange={canChange}
                    canMove={canMove}
                    onOpen={setOpened}
                />
                <Panel
                    boxed
                    title="Site"
                    className="max-lg:order-4"
                    bodyClassName="px-5 pt-2 pb-3"
                >
                    <Rows
                        rows={[
                            ['Address', site.address ?? 'No address'],
                            ...(site.contact
                                ? [
                                      ['Contact', site.contact] as [
                                          string,
                                          string,
                                      ],
                                  ]
                                : []),
                        ]}
                        className="[&_dd]:min-w-0 [&_dd]:break-words"
                    />
                    {site.map && (
                        <a
                            href={site.map}
                            target="_blank"
                            rel="noreferrer"
                            className="flex min-h-11 items-center gap-2 text-sm font-semibold underline underline-offset-4"
                        >
                            <MapPin
                                aria-hidden={true}
                                className="size-4 shrink-0"
                            />
                            {site.pinned
                                ? 'Open the pin on a map'
                                : 'Find the address on a map'}
                        </a>
                    )}
                </Panel>
            </div>

            {(opened === 'dates' || opened === 'new_dates') && (
                <DatesDialog
                    order={order}
                    onAsk={setAsking}
                    onClose={close}
                    canWait={opened === 'new_dates'}
                />
            )}
            {opened === 'status' && (
                <StatusDialog
                    progress={progress}
                    onSaved={(status) =>
                        status === 'delayed' &&
                        stage === 'work' &&
                        canMove &&
                        !order.sent
                            ? setOpened('new_dates')
                            : close()
                    }
                    onClose={close}
                />
            )}
            {opened === 'complete' && (
                <CompleteDialog progress={progress} onClose={close} />
            )}
            {asking && installer && (
                <AskInstallerDialog
                    reference={reference}
                    installer={installer}
                    booking={asking}
                    onClose={() => setAsking(null)}
                />
            )}
            {typeof opened === 'object' &&
                opened !== null &&
                'start' in opened && (
                    <StartDialog
                        progress={progress}
                        project={opened.start}
                        planned={plannedDays(order, opened.start.id)}
                        installer={
                            schedule.projects.find(
                                (one) => one.id === opened.start.id,
                            )?.installed
                                ? (installer?.name ?? null)
                                : null
                        }
                        onClose={close}
                    />
                )}
            {typeof opened === 'object' &&
                opened !== null &&
                'finish' in opened && (
                    <FinishDialog
                        progress={progress}
                        project={opened.finish}
                        onClose={close}
                    />
                )}
            {typeof opened === 'object' &&
                opened !== null &&
                'undo' in opened && (
                    <UndoDialog
                        reference={reference}
                        project={opened.undo}
                        onClose={close}
                    />
                )}
        </>
    );
}

/** The approved days of a project. The form holds the last ones sent, so nothing while those wait. */
function plannedDays({ schedule, progress }: ProjectOrder, id: number) {
    const dates = planOf(schedule, schedule.form).projects.get(id);

    return dates && progress.state.tone === 'green'
        ? range(dates.start, dates.end)
        : null;
}

/** The box with what to do next. On a phone its buttons are in the bar at the bottom. */
function NextStep({
    order,
    canChange,
    canMove,
    onOpen,
}: {
    order: ProjectOrder;
    canChange: boolean;
    canMove: boolean;
    onOpen: (opened: Opened) => void;
}) {
    const { stage, schedule, progress, timeline, planned_finish, late } = order;
    const count = progress.projects.length;
    const finished = count - progress.left;
    const { client } = schedule;
    const ends = timeline?.projects
        .map((project) => project.to)
        .sort()
        .at(-1);
    const spare =
        stage === 'sent' && ends && schedule.target_date
            ? daysBetween(ends, schedule.target_date)
            : null;
    const isReady = stage === 'work' && progress.can_complete;

    const text = {
        schedule: {
            title: 'Your schedule',
            big: 'No dates yet',
            small: 'Set them, then the client approves',
        },
        sent: {
            title: 'With the client',
            big: planned_finish ?? 'Dates sent',
            small: 'Planned finish, not approved yet',
        },
        another: {
            title: 'Your schedule',
            big: 'New dates',
            // The client asked for another date, or the dates passed first.
            small: order.note?.title ?? `${client} asked for another date`,
        },
        work: late
            ? {
                  title: 'Your update',
                  big: late === 'overdue' ? 'Overdue' : 'New dates',
                  small:
                      late === 'overdue'
                          ? `It was to be finished ${order.due}. ${order.sent ? 'New dates wait for the client' : 'Mark it Delayed, or change the dates'}`
                          : 'It is delayed and needs a new completion date',
              }
            : {
                  title: 'Your update',
                  big: `${finished} of ${count}`,
                  small: count === 1 ? 'Project finished' : 'Projects finished',
              },
        closed: {
            title: 'Nothing to do',
            big: schedule.status.label,
            small: schedule.locked ?? 'This order can no longer change.',
        },
    }[stage];

    const rows: [string, string | null][] = [
        [
            'Client wants it by',
            schedule.target_date
                ? toDate(schedule.target_date).toLocaleDateString('en-US', {
                      timeZone: 'UTC',
                      month: 'short',
                      day: 'numeric',
                      year: 'numeric',
                  })
                : 'No date given',
        ],
        [
            spare !== null && spare < 0 ? 'Late by' : 'Time to spare',
            spare === null
                ? null
                : `${Math.abs(spare)} ${Math.abs(spare) === 1 ? 'day' : 'days'}`,
        ],
        ['Sent', stage === 'sent' ? order.sent : null],
        ['Projects', stage === 'schedule' ? String(count) : null],
        [
            'Projects finished',
            stage === 'closed' ? `${finished} of ${count}` : null,
        ],
        [
            'Planned finish',
            stage === 'work' && !isReady ? planned_finish : null,
        ],
        ['Installer', isReady ? null : (schedule.installer?.name ?? null)],
        ['Goes next to', isReady ? 'Accounting' : null],
    ];

    const dates = (variant: 'solid' | 'outline', label: string) => (
        <StaffButton
            size="bar"
            variant={variant}
            onClick={() => onOpen('dates')}
        >
            {label}
        </StaffButton>
    );
    const completeButton = (
        <StaffButton
            size="bar"
            variant={isReady ? 'solid' : 'outline'}
            disabled={!isReady}
            onClick={() => onOpen('complete')}
        >
            Complete the inquiry
        </StaffButton>
    );
    const hasChoices = progress.choices.length > 0;
    const statusButton = hasChoices && (
        <StaffButton
            size="bar"
            variant={
                stage === 'work' && !isReady && late !== 'needs_date'
                    ? 'solid'
                    : 'outline'
            }
            onClick={() => onOpen('status')}
        >
            Update the status
        </StaffButton>
    );
    const buttons = !canChange ? null : stage !== 'work' ? (
        <>
            {stage === 'schedule'
                ? dates('solid', 'Set the dates')
                : stage === 'another'
                  ? dates('solid', 'Set new dates')
                  : dates('outline', 'Change the dates')}
            {statusButton}
        </>
    ) : isReady || hasChoices || canMove ? (
        <>
            {isReady && completeButton}
            {late === 'needs_date' && dates('solid', 'Change the dates')}
            {statusButton}
            {canMove &&
                late !== 'needs_date' &&
                dates('outline', 'Change the dates')}
        </>
    ) : null;

    return (
        <>
            <section
                aria-labelledby="next-step"
                className={cn(decisionBox, 'max-lg:order-2')}
            >
                <div>
                    <h2 id="next-step" className={labelClass}>
                        {text.title}
                    </h2>
                    <p className="mt-2.5 font-display text-[30px] leading-[1.1] font-semibold tracking-[-0.04em] break-words">
                        {text.big}
                    </p>
                    <p className="mt-1 text-[13px] text-quiet">{text.small}</p>
                </div>
                {stage === 'work' && (
                    <p className="flex items-center justify-between gap-2 text-sm text-neutral-600">
                        Status now <Badge {...progress.status} />
                    </p>
                )}
                <Rows
                    rows={rows.filter(
                        (row): row is [string, string] => row[1] !== null,
                    )}
                    className="rounded-md bg-neutral-100 px-3.5 py-2"
                />
                {(buttons || (canChange && !isReady)) && (
                    <div className="flex flex-col gap-2 max-lg:hidden">
                        {buttons}
                        {stage === 'work' && !isReady && completeButton}
                    </div>
                )}
                {canChange && stage === 'work' && !isReady && (
                    <>
                        <div className="lg:hidden">{completeButton}</div>
                        <p className="-mt-1 text-[13px] text-quiet">
                            {progress.blocked ??
                                `You can complete it when ${
                                    count === 1
                                        ? 'the project is'
                                        : count === 2
                                          ? 'both projects are'
                                          : 'every project is'
                                } finished.`}
                        </p>
                    </>
                )}
                {canChange && stage === 'sent' && (
                    <p className="-mt-1 text-[13px] text-quiet">
                        Work starts once {client} approves the dates. You get a
                        notice either way.
                    </p>
                )}
                {canChange &&
                    (stage === 'schedule' ||
                        stage === 'another' ||
                        isReady) && (
                        <p className="-mt-1 text-[13px] text-quiet max-lg:hidden">
                            {isReady || hasChoices
                                ? 'Each opens a window first.'
                                : 'It opens a window first.'}
                        </p>
                    )}
            </section>
            {buttons && <ActionBar>{buttons}</ActionBar>}
        </>
    );
}

function ProjectItem({
    project,
    onStart,
    onFinish,
    onUndo,
}: {
    project: ProgressProject;
    onStart: () => void;
    onFinish: () => void;
    onUndo: () => void;
}) {
    const canUndo = project.can_undo_start || project.can_undo_finish;

    return (
        <li className="flex flex-col gap-3.5 px-5 py-[18px] text-sm">
            <div className="flex items-center gap-3.5">
                <ProjectPhoto src={project.photo} className="size-[52px]" />
                <div className="min-w-0 flex-1">
                    <p className="font-semibold break-words">{project.name}</p>
                    <p className="text-[13px] text-quiet">{project.line}</p>
                </div>
                <Badge {...project.state} />
            </div>
            {project.photos.length > 0 && (
                <ul className="flex flex-wrap gap-2">
                    {project.photos.map((photo) => (
                        <li key={photo.id}>
                            <a
                                href={photo.url}
                                target="_blank"
                                rel="noreferrer"
                                className="block rounded-md outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2"
                            >
                                {photo.is_image ? (
                                    <FinishedPhoto photo={photo} />
                                ) : (
                                    <span className="underline">
                                        {photo.name}
                                    </span>
                                )}
                            </a>
                        </li>
                    ))}
                </ul>
            )}
            {(project.can_start || project.can_finish || canUndo) && (
                <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                    {(project.can_start || project.can_finish) && (
                        <StaffButton
                            size="tap"
                            variant="outline"
                            onClick={project.can_start ? onStart : onFinish}
                        >
                            {project.can_start
                                ? 'Mark as started'
                                : 'Mark as finished'}
                            <span className="sr-only">: {project.name}</span>
                        </StaffButton>
                    )}
                    {canUndo && (
                        <button
                            type="button"
                            onClick={onUndo}
                            className="min-h-11 cursor-pointer rounded-sm text-[13px] text-quiet underline underline-offset-4 outline-none hover:text-neutral-950 focus-visible:ring-2 focus-visible:ring-neutral-950"
                        >
                            {project.can_undo_finish
                                ? 'Undo finished'
                                : 'Undo started'}
                            <span className="sr-only">: {project.name}</span>
                        </button>
                    )}
                </div>
            )}
        </li>
    );
}

/** Every refresh signs a new address. The one that loaded stays, so the photo is not downloaded again. */
function FinishedPhoto({
    photo,
}: {
    photo: ProgressProject['photos'][number];
}) {
    const [kept, setKept] = useState<string | null>(photo.url);
    const src = kept ?? photo.url;

    return (
        <img
            src={src}
            alt={photo.name}
            loading="lazy"
            onLoad={() => setKept(src)}
            // It expired before it loaded, so the newest address is next.
            onError={() => setKept(null)}
            className="size-[72px] rounded-md object-cover"
        />
    );
}

/** One version of the dates, and what the client said. */
function Version({
    version,
    pickup,
}: {
    version: ScheduleVersion;
    pickup: boolean;
}) {
    const { answer } = version;

    return (
        <li className="flex flex-col gap-1 px-5 py-3.5 text-sm break-words">
            <p className="flex flex-wrap items-center gap-2">
                <span className="font-semibold">{version.name}</span>
                {version.in_force && <Badge label="In force" tone="green" />}
                <Badge
                    label={answer?.label ?? 'No answer'}
                    tone={answer?.tone ?? 'slate'}
                />
            </p>
            <p className="text-quiet">
                Sent {version.sent} by {version.by}.{' '}
                {pickup ? 'Pickup' : 'Delivery'} {version.delivery}.
                {version.done && ` Done by ${version.done}.`}
            </p>
            {version.reason && <p>Why: {version.reason}</p>}
            {answer && (
                <p className="text-quiet">
                    {answer.label} {answer.when}
                    {answer.reason && `: ${answer.reason}`}
                    {answer.by && `. ${answer.by}`}.
                </p>
            )}
        </li>
    );
}

function Note({
    tone = 'amber',
    children,
}: {
    tone?: string;
    children: ReactNode;
}) {
    return (
        <p
            className={cn(
                'flex items-start gap-3 rounded-md border px-4 py-3 text-sm',
                tone === 'rose'
                    ? 'border-rose-200 bg-rose-50 text-rose-700'
                    : 'border-amber-200 bg-amber-50 text-amber-900',
            )}
        >
            <TriangleAlert
                aria-hidden={true}
                className="mt-0.5 size-5 shrink-0"
            />
            <span className="min-w-0 break-words">{children}</span>
        </p>
    );
}

Projects.layout = {
    breadcrumbs: [{ title: 'Projects', href: projectsPage() }],
};
