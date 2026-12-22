import { Head, Link, setLayoutProps } from '@inertiajs/react';
import {
    CalendarPlus,
    ChevronLeft,
    CircleAlert,
    MessageCircleMore,
    PenLine,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Details } from '@/components/staff/details';
import {
    EmptyBox,
    fileGroups,
    FilePanels,
    InquiryTabs,
    PeoplePanel,
    ProjectList,
} from '@/components/staff/inquiry-overview';
import { HistoryPanel, siteRows } from '@/components/staff/inquiry-parts';
import { LeadNotes } from '@/components/staff/lead-notes';
import { MoneyPanel, PaymentsTab } from '@/components/staff/money-parts';
import { ProgressSteps } from '@/components/staff/progress-steps';
import type { ProgressStep } from '@/components/staff/progress-steps';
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
    Badge,
    PageHead,
    Panel,
    staffButton,
    StaffButton,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { inquiries, visits } from '@/routes/sales';
import { notes as addNote, show } from '@/routes/sales/inquiries';
import { inbox } from '@/routes/staff';
import { edit } from '@/routes/staff/inquiries';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { Option } from '@/types/marketing';
import type { Money } from '@/types/payments';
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
        payments: Money | null;
        visits: SiteVisitRow[];
        can_visit: boolean;
    };
    can: { edit: boolean; note: boolean };
    history: HistoryEntry[];
    histories: Record<string, string>;
    times: Option[];
    durations: Option[];
};

type Tab =
    | 'overview'
    | 'quotations'
    | 'payments'
    | 'files'
    | 'schedule'
    | 'history';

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
    const files = fileGroups(inquiry, sales.quotations, sales.payments);
    const tabs: [Tab, string, number | null][] = [
        ['overview', 'Overview', null],
        ['quotations', 'Quotations', sales.quotations.length],
        ['payments', 'Payments', sales.payments?.payments.length ?? null],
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
                                href={visits({
                                    query: { book: reference },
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

            <InquiryTabs tabs={tabs} tab={tab} onPick={setTab} />

            <div
                role="tabpanel"
                id="tab-panel"
                aria-labelledby={`tab-${tab}`}
                className="flex flex-col gap-6"
            >
                {tab === 'overview' && (
                    <div className="flex flex-col gap-6 lg:flex-row lg:items-start">
                        <div className="flex min-w-0 flex-col gap-6 lg:flex-1">
                            <ProjectList projects={inquiry.projects} />
                            <HistoryPanel
                                entries={history}
                                kinds={histories}
                                limit={5}
                                onMore={() => setTab('history')}
                            />
                        </div>
                        <div className="flex flex-col gap-6 lg:w-[320px] lg:shrink-0">
                            {sales.payments && (
                                <MoneyPanel money={sales.payments} />
                            )}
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
                            <PeoplePanel inquiry={inquiry} />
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
                            <EmptyBox>
                                No quotation yet. One quotation covers every
                                project in the inquiry.
                            </EmptyBox>
                        )}
                        {sales.quotations.map((quotation) => (
                            <QuotationCard
                                key={quotation.id}
                                quotation={quotation}
                            />
                        ))}
                    </>
                )}

                {tab === 'payments' && (
                    <PaymentsTab money={sales.payments} readOnly />
                )}

                {tab === 'files' && <FilePanels groups={files} />}

                {tab === 'schedule' && (
                    <>
                        {sales.can_visit && (
                            <div>
                                <Link
                                    href={visits({
                                        query: { book: reference },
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
                            <EmptyBox>No site visits yet.</EmptyBox>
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

InquiryPage.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiries() }],
};
