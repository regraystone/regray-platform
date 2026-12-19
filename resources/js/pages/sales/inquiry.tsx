import { Head, Link, setLayoutProps } from '@inertiajs/react';
import {
    CalendarPlus,
    ChevronDown,
    ChevronLeft,
    CircleAlert,
    MessageCircleMore,
    PenLine,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Details } from '@/components/staff/details';
import { FileLinks } from '@/components/staff/file-links';
import { HistoryPanel, siteRows } from '@/components/staff/inquiry-parts';
import { LeadNotes } from '@/components/staff/lead-notes';
import { ProgressSteps } from '@/components/staff/progress-steps';
import type { ProgressStep } from '@/components/staff/progress-steps';
import { ProjectPhoto } from '@/components/staff/project-photo';
import {
    QuotationCard,
    WithdrawButton,
} from '@/components/staff/quotation-card';
import { QuoteButton } from '@/components/staff/quote-button';
import { SiteVisitCard } from '@/components/staff/site-visit-card';
import { StatusDialog } from '@/components/staff/status-dialog';
import type { StatusAction } from '@/components/staff/status-dialog';
import {
    ActionBar,
    Avatar,
    Badge,
    EmptyRow,
    PageHead,
    Panel,
    staffButton,
    StaffButton,
    TabCount,
    tabClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { inquiries } from '@/routes/sales';
import { notes as addNote, show } from '@/routes/sales/inquiries';
import { create as bookSiteVisit } from '@/routes/sales/site-visits';
import { inbox } from '@/routes/staff';
import { edit } from '@/routes/staff/inquiries';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { Option } from '@/types/marketing';
import type {
    QuotationSummary,
    QuoteAction,
    SiteVisitRow,
} from '@/types/sales';

type Props = {
    inquiry: InquiryDetail;
    sales: {
        next: { text: string; mine: boolean };
        steps: ProgressStep[];
        banner: {
            title: string;
            text: string;
            tone: 'amber' | 'rose' | 'slate';
            withdraw: number | null;
        } | null;
        actions: StatusAction[];
        quote: QuoteAction;
        quotations: QuotationSummary[];
        visits: SiteVisitRow[];
        can_visit: boolean;
    };
    can: { edit: boolean; note: boolean };
    history: HistoryEntry[];
    histories: Record<string, string>;
    times: Option[];
    durations: Option[];
};

type Tab = 'overview' | 'quotations' | 'files' | 'schedule' | 'history';

const banners = {
    amber: 'border-amber-200 bg-amber-50 text-amber-800',
    rose: 'border-rose-200 bg-rose-50 text-rose-700',
    slate: 'border-slate-200 bg-slate-50 text-slate-700',
};

export default function InquiryPage({
    inquiry,
    sales,
    can,
    history,
    histories,
    times,
    durations,
}: Props) {
    const { reference, client } = inquiry;
    const [tab, setTab] = useState<Tab>('overview');
    const latest = sales.quotations[0];
    const files = [
        ...inquiry.projects
            .filter((project) => project.files.length > 0)
            .map((project) => ({
                key: `project-${project.id}`,
                title: `${project.name}, from the client`,
                files: project.files,
            })),
        ...sales.quotations
            .map((quotation) => ({
                key: `quotation-${quotation.id}`,
                title: `Quotation ${quotation.name}`,
                files: [
                    ...(quotation.letter ? [quotation.letter] : []),
                    ...quotation.drawings,
                ],
            }))
            .filter((group) => group.files.length > 0),
    ];
    const tabs: [Tab, string, number | null][] = [
        ['overview', 'Overview', null],
        ['quotations', 'Quotations', sales.quotations.length],
        [
            'files',
            'Files',
            files.reduce((sum, group) => sum + group.files.length, 0),
        ],
        ['schedule', 'Schedule', null],
        ['history', 'History', history.length],
    ];

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Inquiries', href: inquiries() },
                { title: reference, href: show(reference) },
            ],
        });
    }, [reference]);

    const chat = (className?: string) =>
        inquiry.group_chat_id !== null && (
            <Link
                href={inbox({ query: { chat: inquiry.group_chat_id } })}
                className={cn(staffButton({ variant: 'outline' }), className)}
            >
                <MessageCircleMore aria-hidden={true} className="size-4" />
                <span className="max-lg:hidden">Open chat</span>
                <span className="lg:hidden">Chat</span>
            </Link>
        );

    return (
        <>
            <Head title={`${reference}, ${inquiry.title}`} />
            <Link
                href={inquiries()}
                className="-mb-2 flex min-h-9 items-center gap-1.5 text-xs font-bold tracking-[0.08em] uppercase lg:hidden"
            >
                <ChevronLeft aria-hidden={true} className="size-4" /> Inquiries
            </Link>
            <PageHead
                title={reference}
                plain
                badge={<Badge {...inquiry.status} />}
                action={
                    <div className="flex gap-2">
                        {can.edit && (
                            <Link
                                href={edit(reference)}
                                className={staffButton({ variant: 'outline' })}
                            >
                                <PenLine
                                    aria-hidden={true}
                                    className="size-4"
                                />
                                Edit details
                            </Link>
                        )}
                        {chat()}
                        {sales.actions.length > 0 && (
                            <StatusDialog
                                reference={reference}
                                actions={sales.actions}
                                trigger={
                                    <StaffButton>Update status</StaffButton>
                                }
                            />
                        )}
                    </div>
                }
            >
                {inquiry.title}, for {client.name}. Sent {inquiry.sent}.
            </PageHead>

            <ProgressSteps steps={sales.steps} />

            {sales.banner ? (
                <section
                    aria-label="What is happening"
                    className={cn(
                        'flex flex-col gap-3 rounded-md border p-4 lg:mb-8 lg:flex-row lg:items-center',
                        banners[sales.banner.tone],
                    )}
                >
                    <CircleAlert
                        aria-hidden={true}
                        className="hidden size-5 shrink-0 lg:block"
                    />
                    <p className="flex-1">
                        <strong>{sales.banner.title}</strong>{' '}
                        {sales.banner.text}
                    </p>
                    {sales.banner.withdraw !== null ? (
                        <WithdrawButton
                            reference={reference}
                            revision={sales.banner.withdraw}
                        />
                    ) : (
                        !sales.quote.blocked && (
                            <QuoteButton
                                reference={reference}
                                quote={sales.quote}
                                variant="outline"
                            />
                        )
                    )}
                </section>
            ) : (
                <section
                    aria-label="What is next"
                    className="flex flex-col gap-3 rounded-md border border-neutral-200 p-4 lg:mb-8 lg:flex-row lg:items-center"
                >
                    <p className="flex-1">
                        <strong>Next:</strong> {sales.next.text}.
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {sales.can_visit && (
                            <Link
                                href={bookSiteVisit({
                                    query: { inquiry: reference },
                                })}
                                className={staffButton({
                                    variant: 'outline',
                                    size: 'tap',
                                })}
                            >
                                <CalendarPlus
                                    aria-hidden={true}
                                    className="size-4"
                                />
                                Book a site visit
                            </Link>
                        )}
                        {!sales.quote.blocked && (
                            <QuoteButton
                                reference={reference}
                                quote={sales.quote}
                            />
                        )}
                    </div>
                </section>
            )}

            <div
                role="tablist"
                aria-label="Parts of the inquiry"
                className="-mx-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:mb-6 lg:gap-1 lg:border-b lg:border-neutral-200 lg:px-0"
            >
                {tabs.map(([name, label, count]) => (
                    <button
                        key={name}
                        type="button"
                        role="tab"
                        id={`tab-${name}`}
                        aria-selected={tab === name}
                        aria-controls="tab-panel"
                        onClick={() => setTab(name)}
                        className={cn('cursor-pointer', tabClass(tab === name))}
                    >
                        {label}
                        {count !== null && <TabCount count={count} />}
                    </button>
                ))}
            </div>

            <div
                role="tabpanel"
                id="tab-panel"
                aria-labelledby={`tab-${tab}`}
                className="flex flex-col gap-6"
            >
                {tab === 'overview' && (
                    <div className="flex flex-col gap-6 lg:flex-row lg:items-start">
                        <div className="flex min-w-0 flex-col gap-6 lg:flex-1">
                            <Projects projects={inquiry.projects} />
                            <HistoryPanel
                                entries={history}
                                kinds={histories}
                                limit={5}
                                onMore={() => setTab('history')}
                            />
                        </div>
                        <div className="flex flex-col gap-6 lg:w-[320px] lg:shrink-0">
                            {latest && (
                                <Panel
                                    title="Latest quotation"
                                    bodyClassName="p-4 lg:p-5"
                                >
                                    <Details
                                        rows={[
                                            ['Revision', latest.name],
                                            ['Total', latest.total],
                                            ['Initial payment', latest.initial],
                                            ['Status', latest.status.label],
                                        ]}
                                    />
                                </Panel>
                            )}
                            <Panel
                                title="Client and site"
                                bodyClassName="p-4 lg:p-5"
                            >
                                <Details
                                    rows={[
                                        ['Client', client.name],
                                        ['Company', client.company],
                                        ['Phone', client.phone],
                                        ['Email', client.email],
                                        [
                                            'Account',
                                            client.has_account ? 'Yes' : 'None',
                                        ],
                                        ...siteRows(inquiry),
                                    ]}
                                />
                            </Panel>
                            <Panel
                                title="People"
                                bodyClassName="flex flex-col gap-3 p-4 lg:p-5"
                            >
                                {[
                                    ...(inquiry.lead.owner
                                        ? [
                                              {
                                                  name: inquiry.lead.owner,
                                                  role: 'Marketing, lead owner',
                                              },
                                          ]
                                        : []),
                                    ...inquiry.team,
                                ].map((person) => (
                                    <div
                                        key={person.name}
                                        className="flex items-center gap-3"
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
                                    </div>
                                ))}
                            </Panel>
                            {(can.note || inquiry.notes.length > 0) && (
                                <Panel title="Notes" bodyClassName="p-4 lg:p-5">
                                    {can.note && (
                                        <p className="mb-3 text-[13px] text-quiet">
                                            This client has no group chat. Write
                                            what you agree on by phone here.
                                        </p>
                                    )}
                                    <LeadNotes
                                        action={addNote(reference)}
                                        notes={inquiry.notes}
                                        canAdd={can.note}
                                    />
                                </Panel>
                            )}
                        </div>
                    </div>
                )}

                {tab === 'quotations' && (
                    <>
                        {!sales.quote.blocked && (
                            <div>
                                <QuoteButton
                                    reference={reference}
                                    quote={sales.quote}
                                />
                            </div>
                        )}
                        {sales.quotations.length === 0 && (
                            <Empty>
                                No quotation yet. One quotation covers every
                                project in the inquiry.
                            </Empty>
                        )}
                        {sales.quotations.map((quotation) => (
                            <QuotationCard
                                key={quotation.id}
                                quotation={quotation}
                            />
                        ))}
                    </>
                )}

                {tab === 'files' && (
                    <>
                        {files.length === 0 && <Empty>No files yet.</Empty>}
                        {files.map((group) => (
                            <Panel
                                key={group.key}
                                title={group.title}
                                bodyClassName="p-4 lg:p-5"
                            >
                                <FileLinks files={group.files} />
                            </Panel>
                        ))}
                    </>
                )}

                {tab === 'schedule' && (
                    <>
                        {sales.can_visit && (
                            <div>
                                <Link
                                    href={bookSiteVisit({
                                        query: { inquiry: reference },
                                    })}
                                    className={staffButton({ size: 'tap' })}
                                >
                                    <CalendarPlus
                                        aria-hidden={true}
                                        className="size-4"
                                    />
                                    Book a site visit
                                </Link>
                            </div>
                        )}
                        {sales.visits.length === 0 && (
                            <Empty>No site visits yet.</Empty>
                        )}
                        {sales.visits.map((visit) => (
                            <SiteVisitCard
                                key={visit.id}
                                visit={visit}
                                times={times}
                                durations={durations}
                                className="lg:max-w-[640px]"
                            />
                        ))}
                    </>
                )}

                {tab === 'history' && (
                    <HistoryPanel entries={history} kinds={histories} />
                )}
            </div>

            <ActionBar>
                <div className="flex gap-2">
                    {sales.actions.length > 0 && (
                        <StatusDialog
                            reference={reference}
                            actions={sales.actions}
                            trigger={
                                <StaffButton size="bar" className="flex-1">
                                    Update status
                                </StaffButton>
                            }
                        />
                    )}
                    {can.edit && (
                        <Link
                            href={edit(reference)}
                            className={staffButton({
                                variant: 'outline',
                                className: 'min-h-12',
                            })}
                        >
                            <PenLine aria-hidden={true} className="size-4" />
                            Edit
                        </Link>
                    )}
                    {chat('min-h-12')}
                </div>
            </ActionBar>
        </>
    );
}

function Empty({ children }: { children: string }) {
    return (
        <div className="rounded-md border border-neutral-200">
            <EmptyRow>{children}</EmptyRow>
        </div>
    );
}

/** The projects, each opening to what the client asked for. */
function Projects({ projects }: { projects: InquiryDetail['projects'] }) {
    return (
        <Panel title="Projects">
            <ul className="divide-y divide-neutral-200">
                {projects.map((project) => (
                    <li key={project.id}>
                        <details className="group">
                            <summary className="flex cursor-pointer list-none items-center gap-3 px-4 py-3 outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-inset lg:px-5 [&::-webkit-details-marker]:hidden">
                                <ProjectPhoto
                                    src={project.photo}
                                    className="size-12"
                                />
                                <span className="min-w-0 flex-1 lg:grid lg:grid-cols-2 lg:gap-4">
                                    <span className="block min-w-0">
                                        <span className="block font-semibold">
                                            {project.name}
                                        </span>
                                        <span className="block text-[13px] text-quiet">
                                            {project.service}
                                        </span>
                                    </span>
                                    <span className="block min-w-0 max-lg:text-[13px]">
                                        {project.items.length === 0 &&
                                            project.wants_stone_advice &&
                                            'Wants Regray to recommend a stone'}
                                        {project.items
                                            .slice(0, 2)
                                            .map((item) => (
                                                <span
                                                    key={item.id}
                                                    className="block"
                                                >
                                                    {item.name}
                                                    <span className="block text-[13px] text-quiet">
                                                        {item.details}
                                                    </span>
                                                </span>
                                            ))}
                                        {project.items.length > 2 && (
                                            <span className="block text-[13px] text-quiet">
                                                and {project.items.length - 2}{' '}
                                                more
                                            </span>
                                        )}
                                    </span>
                                </span>
                                <ChevronDown
                                    aria-hidden={true}
                                    className="size-5 shrink-0 transition-transform group-open:rotate-180"
                                />
                            </summary>
                            <div className="flex flex-col gap-4 border-t border-dashed border-neutral-300 px-4 py-4 lg:px-5">
                                <Details
                                    rows={[
                                        ...project.items.map(
                                            (item): [string, string] => [
                                                item.name,
                                                [
                                                    `${item.quantity} ${item.quantity === 1 ? 'piece' : 'pieces'}`,
                                                    item.details,
                                                ]
                                                    .filter(Boolean)
                                                    .join(', '),
                                            ],
                                        ),
                                        ...project.answers.map(
                                            (row): [string, string] => [
                                                row.question,
                                                row.answer,
                                            ],
                                        ),
                                        [
                                            'Preferred brands',
                                            project.brands.join(', '),
                                        ],
                                        [
                                            'Stone advice',
                                            project.wants_stone_advice
                                                ? 'Wants Regray to recommend one'
                                                : null,
                                        ],
                                    ]}
                                />
                                {project.notes && (
                                    <p className="whitespace-pre-line">
                                        {project.notes}
                                    </p>
                                )}
                                {project.files.length > 0 && (
                                    <FileLinks files={project.files} />
                                )}
                            </div>
                        </details>
                    </li>
                ))}
            </ul>
        </Panel>
    );
}

InquiryPage.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiries() }],
};
