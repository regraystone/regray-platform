import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { Check, Clock, Image, Lock, Minus, PenLine } from 'lucide-react';
import type { ReactNode } from 'react';
import { Details } from '@/components/staff/details';
import { historyIcons } from '@/components/staff/inquiry-parts';
import { LeadNotes } from '@/components/staff/lead-notes';
import { Avatar, EmptyRow, Panel } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { InquiryStep } from '@/types/sales';

export type InquiryTab =
    | 'overview'
    | 'projects'
    | 'quotations'
    | 'payments'
    | 'materials'
    | 'documents'
    | 'activity';

/** The address of a tab. */
export type TabHref = (tab: InquiryTab) => InertiaLinkProps['href'];

const LATEST = 4;

/** A link or button at the right of a box's title. */
export const asideClass =
    'inline-flex min-h-11 items-center text-[13px] font-semibold text-neutral-950 underline underline-offset-4';

export function EmptyBox({ children }: { children: ReactNode }) {
    return (
        <div className="rounded-md border border-neutral-200">
            <EmptyRow>{children}</EmptyRow>
        </div>
    );
}

/** Where an inquiry stands, and who and what it is about. */
export function InquiryOverview({
    inquiry,
    steps,
    history,
    tabHref,
    addNote,
    noteAction,
    money,
}: {
    inquiry: InquiryDetail;
    steps: InquiryStep[];
    history: HistoryEntry[];
    tabHref: TabHref;
    /** Where a new note goes, for who can add one. */
    addNote?: { url: string; method: 'post' };
    /** The button that opens a window for a new note, instead of addNote. */
    noteAction?: ReactNode;
    /** What was asked and paid, at the top of the side. */
    money?: ReactNode;
}) {
    const { client, address } = inquiry;
    const at = steps.findIndex((step) => step.state === 'current');
    const team = [
        ...(inquiry.lead.owner
            ? [{ name: inquiry.lead.owner, role: 'Marketing, lead owner' }]
            : []),
        ...inquiry.team,
    ];

    return (
        // On a phone the client comes right after the progress.
        <div className="flex flex-col gap-5 lg:grid lg:grid-cols-[minmax(0,1fr)_320px] lg:items-start lg:gap-6">
            <div className="contents lg:flex lg:min-w-0 lg:flex-col lg:gap-6">
                <Panel
                    boxed
                    title="Progress"
                    aside={at >= 0 && `Step ${at + 1} of ${steps.length}`}
                    bodyClassName="px-5 py-2"
                >
                    <ol>
                        {steps.map((step) => (
                            <Step key={step.label} step={step} />
                        ))}
                    </ol>
                </Panel>
                <Panel
                    boxed
                    title="Projects"
                    aside={
                        <TabLink href={tabHref('projects')}>
                            See the details
                        </TabLink>
                    }
                    className="max-lg:order-2"
                    bodyClassName="px-5 py-2"
                >
                    <ul className="divide-y divide-dashed divide-neutral-300">
                        {inquiry.projects.map((project) => (
                            <li
                                key={project.id}
                                className="flex items-center gap-3.5 py-2.5"
                            >
                                <Swatch
                                    src={project.photo}
                                    className="size-11"
                                />
                                <span className="min-w-0">
                                    <span className="block font-semibold">
                                        {project.name}
                                    </span>
                                    <span className="block text-[13px] text-quiet">
                                        {projectSummary(project)}
                                    </span>
                                </span>
                            </li>
                        ))}
                    </ul>
                </Panel>
                <Panel
                    boxed
                    title="Latest activity"
                    aside={
                        <TabLink href={tabHref('activity')}>
                            See all {history.length}
                        </TabLink>
                    }
                    className="max-lg:order-2"
                    bodyClassName="px-5 py-2"
                >
                    <ol className="divide-y divide-dashed divide-neutral-300">
                        {history.slice(0, LATEST).map((entry) => {
                            const Icon = historyIcons[entry.kind] ?? PenLine;

                            return (
                                <li
                                    key={entry.id}
                                    className="flex gap-3.5 py-3 max-lg:nth-4:hidden"
                                >
                                    <span className="grid size-[34px] shrink-0 place-items-center rounded-full bg-neutral-100">
                                        <Icon
                                            aria-hidden={true}
                                            className="size-4"
                                        />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap justify-between gap-x-4">
                                            <p className="font-semibold">
                                                {entry.title}
                                            </p>
                                            <p className="text-[13px] text-quiet">
                                                {entry.when}
                                            </p>
                                        </div>
                                        <p className="text-[13px] break-words text-quiet">
                                            {[entry.by, entry.detail]
                                                .filter(Boolean)
                                                .join('. ')}
                                        </p>
                                    </div>
                                </li>
                            );
                        })}
                    </ol>
                </Panel>
            </div>
            <div className="contents lg:flex lg:min-w-0 lg:flex-col lg:gap-6">
                {money && <div className="max-lg:order-1">{money}</div>}
                <Panel
                    boxed
                    title="Client"
                    className="max-lg:order-1"
                    bodyClassName="px-5 py-2"
                >
                    <div className="flex items-center gap-3 py-2.5">
                        <Avatar name={client.name} className="size-11" />
                        <div className="min-w-0">
                            <p className="font-semibold">{client.name}</p>
                            <p className="text-[13px] text-quiet">
                                {client.has_account
                                    ? 'Has an account'
                                    : 'No account'}
                            </p>
                        </div>
                    </div>
                    <div className="py-2.5">
                        <Details
                            rows={[
                                ['Company', client.company],
                                ['Phone', client.phone],
                                ['Email', client.email],
                                ['How it came in', inquiry.source],
                            ]}
                        />
                    </div>
                </Panel>
                <Panel
                    boxed
                    title="Site and delivery"
                    className="max-lg:order-1"
                    bodyClassName="px-5 py-[18px]"
                >
                    <Details
                        rows={[
                            ['Address', address?.line],
                            ['Landmark', address?.landmark],
                            [
                                'Contact at the site',
                                [address?.contact_name, address?.contact_phone]
                                    .filter(Boolean)
                                    .join(', '),
                            ],
                            ['Property type', inquiry.property_type],
                            ['How they get it', inquiry.delivery_method],
                        ]}
                    />
                </Panel>
                <Panel
                    boxed
                    title="Team"
                    aside={`${team.length} ${team.length === 1 ? 'person' : 'people'}`}
                    className="max-lg:order-1"
                    bodyClassName="px-5 py-2"
                >
                    {team.length === 0 && (
                        <p className="py-2.5 text-quiet">
                            Nobody claimed this lead yet.
                        </p>
                    )}
                    <ul className="divide-y divide-dashed divide-neutral-300">
                        {team.map((person) => (
                            <li
                                key={person.role}
                                className="flex items-center gap-3 py-2.5"
                            >
                                <Avatar name={person.name} />
                                <div>
                                    <p className="font-semibold">
                                        {person.name}
                                    </p>
                                    <p className="text-[13px] text-quiet">
                                        {person.role}
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ul>
                </Panel>
                {(addNote || noteAction || inquiry.notes.length > 0) && (
                    <Panel
                        boxed
                        title="Notes"
                        aside={noteAction}
                        className="max-lg:order-1"
                        bodyClassName="p-5"
                    >
                        {addNote && (
                            <p className="mb-3 text-[13px] text-quiet">
                                This client has no group chat. Write what you
                                agree on by phone here.
                            </p>
                        )}
                        <LeadNotes
                            action={addNote}
                            notes={inquiry.notes}
                            canAdd={!!addNote}
                        />
                    </Panel>
                )}
            </div>
        </div>
    );
}

const stepIcons = { done: Check, current: Clock, skipped: Minus, locked: Lock };

/** One step: who does it, and when it was done. */
function Step({ step }: { step: InquiryStep }) {
    const Icon = stepIcons[step.state];
    const isReached = step.state === 'done' || step.state === 'current';

    return (
        <li
            aria-current={step.state === 'current' ? 'step' : undefined}
            className="group relative flex items-center gap-3.5 py-2"
        >
            <span
                aria-hidden={true}
                className={cn(
                    'grid size-7 shrink-0 place-items-center rounded-full border',
                    step.state === 'done' &&
                        'border-neutral-900 bg-neutral-900 text-neutral-50',
                    step.state === 'current' &&
                        'border-amber-500 bg-amber-50 text-amber-800',
                    !isReached && 'border-neutral-300 bg-white text-quiet',
                )}
            >
                <Icon className="size-3.5" />
            </span>
            <span
                aria-hidden={true}
                className={cn(
                    'absolute top-[38px] -bottom-2 left-[13px] w-0.5 group-last:hidden',
                    step.state === 'done' ? 'bg-neutral-900' : 'bg-neutral-200',
                )}
            />
            <span className="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-2.5">
                <span
                    className={cn(
                        'basis-[150px]',
                        isReached ? 'font-bold' : 'font-medium text-quiet',
                    )}
                >
                    {step.label}
                </span>
                <span className="flex-1 basis-40 text-[13px] text-quiet">
                    {step.who}
                </span>
            </span>
            <span
                className={cn(
                    'text-[13px] whitespace-nowrap',
                    isReached ? 'font-semibold' : 'text-quiet',
                )}
            >
                {step.when}
            </span>
        </li>
    );
}

function TabLink({
    href,
    children,
}: {
    href: InertiaLinkProps['href'];
    children: ReactNode;
}) {
    return (
        <Link href={href} preserveScroll className={asideClass}>
            {children}
        </Link>
    );
}

/** The photo of a stone or furniture. Its name is beside it. */
export function Swatch({
    src,
    className,
}: {
    src: string | null;
    className?: string;
}) {
    return src ? (
        <img
            src={src}
            alt=""
            loading="lazy"
            className={cn(
                'shrink-0 rounded-[6px] border border-neutral-200 object-cover',
                className,
            )}
        />
    ) : (
        <span
            aria-hidden={true}
            className={cn(
                'grid shrink-0 place-items-center rounded-[6px] border border-neutral-200 bg-neutral-100 text-quiet',
                className,
            )}
        >
            <Image className="size-4" />
        </span>
    );
}

/** "La Luz, 60 × 320 cm, 20 mm and 2 more" */
function projectSummary(project: InquiryDetail['projects'][number]): string {
    const [first, ...others] = project.items;

    if (!first) {
        return project.wants_stone_advice
            ? 'Wants Regray to recommend a stone'
            : project.service;
    }

    return `${[first.name, first.details].filter(Boolean).join(', ')}${others.length > 0 ? ` and ${others.length} more` : ''}`;
}
