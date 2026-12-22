import { Head, Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { ChevronLeft, CircleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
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
import { QuotationCard } from '@/components/staff/quotation-card';
import { SiteVisitCard } from '@/components/staff/site-visit-card';
import { Badge, PageHead, Panel, staffButton } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { Review } from '@/types/owner';
import type { Money } from '@/types/payments';
import type { QuotationSummary, SiteVisitRow } from '@/types/sales';

export type InquiryProps = {
    inquiry: InquiryDetail;
    progress: {
        next: string;
        steps: ProgressStep[];
        banner: {
            title: string;
            text: string;
            tone: 'amber' | 'rose' | 'slate';
        } | null;
        /** What waits for the Owner. */
        review: Review | null;
        payments: Money | null;
        quotations: QuotationSummary[];
        visits: SiteVisitRow[];
    };
    history: HistoryEntry[];
    histories: Record<string, string>;
};

export type InquiryTab =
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

/** An inquiry for who reads it without changing it: the Owner and Accounting. */
export function InquiryView({
    inquiry,
    progress,
    history,
    histories,
    list,
    tab,
    onTab,
    action,
    money,
    payments,
}: InquiryProps & {
    /** The page with all inquiries. */
    list: NonNullable<InertiaLinkProps['href']>;
    tab: InquiryTab;
    onTab: (tab: InquiryTab) => void;
    action?: ReactNode;
    /** Takes the place of the plain payments box and tab. */
    money?: ReactNode;
    payments?: ReactNode;
}) {
    const { reference, client } = inquiry;
    const { banner, quotations, visits } = progress;
    const latest = quotations[0];
    const files = fileGroups(inquiry, quotations, progress.payments);

    return (
        <>
            <Head title={`${reference}, ${inquiry.title}`} />
            <Link
                href={list}
                className="-mb-2 flex min-h-9 items-center gap-1.5 text-xs font-bold tracking-[0.08em] uppercase lg:hidden"
            >
                <ChevronLeft aria-hidden={true} className="size-4" /> Inquiries
            </Link>
            <PageHead
                title={reference}
                plain
                badge={<Badge {...inquiry.status} />}
                action={action}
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
                        <strong>{progress.review.title}</strong> {banner?.text}
                    </p>
                    <Link
                        href={progress.review.url}
                        className={staffButton({ size: 'tap' })}
                    >
                        {progress.review.button}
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
                        'payments',
                        'Payments',
                        progress.payments?.payments.length ?? null,
                    ],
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
                onPick={onTab}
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
                                onMore={() => onTab('history')}
                            />
                        </div>
                        <div className="flex flex-col gap-6 lg:w-[320px] lg:shrink-0">
                            {money ??
                                (progress.payments && (
                                    <MoneyPanel money={progress.payments} />
                                ))}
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

                {tab === 'payments' &&
                    (payments ?? (
                        <PaymentsTab money={progress.payments} readOnly />
                    ))}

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

            {action && <div className="lg:hidden [&>*]:w-full">{action}</div>}
        </>
    );
}
