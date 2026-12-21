import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { ChevronLeft, CircleAlert, MessageCircleMore } from 'lucide-react';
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
import { ProgressSteps } from '@/components/staff/progress-steps';
import type { ProgressStep } from '@/components/staff/progress-steps';
import { QuotationCard } from '@/components/staff/quotation-card';
import { SiteVisitCard } from '@/components/staff/site-visit-card';
import { Badge, PageHead, Panel, staffButton } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { inquiries } from '@/routes/owner';
import { show as review } from '@/routes/owner/approvals';
import { show } from '@/routes/owner/inquiries';
import { inbox } from '@/routes/staff';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { QuotationSummary, SiteVisitRow } from '@/types/sales';

type Props = {
    inquiry: InquiryDetail;
    progress: {
        next: string;
        steps: ProgressStep[];
        banner: {
            title: string;
            text: string;
            tone: 'amber' | 'rose' | 'slate';
        } | null;
        /** The quotation that waits for the Owner. */
        review: { id: number; name: string } | null;
        quotations: QuotationSummary[];
        visits: SiteVisitRow[];
    };
    history: HistoryEntry[];
    histories: Record<string, string>;
};

type Tab = 'overview' | 'quotations' | 'files' | 'schedule' | 'history';

const banners = {
    amber: 'border-amber-200 bg-amber-50 text-amber-800',
    rose: 'border-rose-200 bg-rose-50 text-rose-700',
    slate: 'border-slate-200 bg-slate-50 text-slate-700',
};

/** An inquiry as the Owner reads it. Only its team changes it. */
export default function InquiryPage({
    inquiry,
    progress,
    history,
    histories,
}: Props) {
    const { reference, client } = inquiry;
    const { banner, quotations, visits } = progress;
    const [tab, setTab] = useState<Tab>('overview');
    const latest = quotations[0];
    const files = fileGroups(inquiry, quotations);

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Inquiries', href: inquiries() },
                { title: reference, href: show(reference) },
            ],
        });
    }, [reference]);

    const chat = inquiry.group_chat_id !== null && (
        <Link
            href={inbox({ query: { chat: inquiry.group_chat_id } })}
            className={staffButton({ variant: 'outline' })}
        >
            <MessageCircleMore aria-hidden={true} className="size-4" />
            Read chat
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
                action={chat}
            >
                {inquiry.title}, for {client.name}. Sent {inquiry.sent}.
            </PageHead>

            <ProgressSteps steps={progress.steps} />

            {progress.review ? (
                <section
                    aria-label="What is next"
                    className={cn(
                        'flex flex-col gap-3 rounded-md border p-4 lg:mb-8 lg:flex-row lg:items-center',
                        banners.amber,
                    )}
                >
                    <CircleAlert
                        aria-hidden={true}
                        className="hidden size-5 shrink-0 lg:block"
                    />
                    <p className="flex-1">
                        <strong>
                            Quotation {progress.review.name} waits for your
                            approval.
                        </strong>{' '}
                        {banner?.text}
                    </p>
                    <Link
                        href={review(progress.review.id)}
                        className={staffButton({ size: 'tap' })}
                    >
                        Review {progress.review.name}
                    </Link>
                </section>
            ) : (
                <section
                    aria-label="What is next"
                    className={cn(
                        'rounded-md border p-4 lg:mb-8',
                        banner ? banners[banner.tone] : 'border-neutral-200',
                    )}
                >
                    {banner ? (
                        <p>
                            <strong>{banner.title}</strong> {banner.text}
                        </p>
                    ) : (
                        <p>
                            <strong>Next:</strong> {progress.next}.
                        </p>
                    )}
                </section>
            )}

            <InquiryTabs
                tabs={[
                    ['overview', 'Overview', null],
                    ['quotations', 'Quotations', quotations.length],
                    [
                        'files',
                        'Files',
                        files.reduce(
                            (sum, group) => sum + group.files.length,
                            0,
                        ),
                    ],
                    ['schedule', 'Schedule', null],
                    ['history', 'History', history.length],
                ]}
                tab={tab}
                onPick={setTab}
            />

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
                            {inquiry.notes.length > 0 && (
                                <Panel title="Notes" bodyClassName="p-4 lg:p-5">
                                    <LeadNotes
                                        notes={inquiry.notes}
                                        canAdd={false}
                                    />
                                </Panel>
                            )}
                        </div>
                    </div>
                )}

                {tab === 'quotations' && (
                    <>
                        {quotations.length === 0 && (
                            <EmptyBox>No quotation yet.</EmptyBox>
                        )}
                        {quotations.map((quotation) => (
                            <QuotationCard
                                key={quotation.id}
                                quotation={quotation}
                                readOnly
                            />
                        ))}
                    </>
                )}

                {tab === 'files' && <FilePanels groups={files} />}

                {tab === 'schedule' && (
                    <>
                        {visits.length === 0 && (
                            <EmptyBox>No site visits yet.</EmptyBox>
                        )}
                        {visits.map((visit) => (
                            <SiteVisitCard
                                key={visit.id}
                                visit={visit}
                                times={[]}
                                durations={[]}
                                className="lg:max-w-[640px]"
                            />
                        ))}
                    </>
                )}

                {tab === 'history' && (
                    <HistoryPanel entries={history} kinds={histories} />
                )}
            </div>

            {chat && <div className="lg:hidden [&>a]:w-full">{chat}</div>}
        </>
    );
}

InquiryPage.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiries() }],
};
