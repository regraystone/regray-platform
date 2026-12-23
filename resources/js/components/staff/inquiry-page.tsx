import { Head, Link, setLayoutProps } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { Check, ChevronLeft, Clock } from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { InquiryActivity } from '@/components/staff/inquiry-activity';
import { InquiryDocuments } from '@/components/staff/inquiry-documents';
import { InquiryMaterials } from '@/components/staff/inquiry-materials';
import { InquiryOverview } from '@/components/staff/inquiry-overview';
import type { InquiryTab, TabHref } from '@/components/staff/inquiry-overview';
import { InquiryProjects } from '@/components/staff/inquiry-projects';
import { InquiryQuotations } from '@/components/staff/inquiry-quotations';
import { MoneyPanel, PaymentsTab } from '@/components/staff/money-parts';
import { ActionBar, Badge, PageHead } from '@/components/staff/ui';
import { cn, toUrl } from '@/lib/utils';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { InquiryProgress, QuoteAction } from '@/types/sales';

const tones: Record<InquiryProgress['next']['tone'], string> = {
    amber: 'border-amber-200 bg-amber-50 text-amber-800',
    rose: 'border-rose-200 bg-rose-50 text-rose-800',
    slate: 'border-slate-200 bg-slate-50 text-slate-700',
    green: 'border-emerald-200 bg-emerald-50 text-emerald-800',
};

/** The page of an inquiry, for every role. Each gives it their own buttons. */
export function InquiryPage({
    tab,
    inquiry,
    progress,
    history,
    histories,
    listHref,
    tabHref,
    actions,
    keepActions = false,
    bar,
    nextActions,
    addNote,
    noteAction,
    quote,
    money,
    payments,
}: {
    tab: InquiryTab;
    inquiry: InquiryDetail;
    progress: InquiryProgress;
    history: HistoryEntry[];
    histories: Record<string, string>;
    listHref: InertiaLinkProps['href'];
    tabHref: TabHref;
    actions?: ReactNode;
    /** They stay beside the title on a phone. */
    keepActions?: boolean;
    /** The same actions on a phone, at the bottom. */
    bar?: ReactNode;
    /** The buttons for what happens next. */
    nextActions?: ReactNode;
    /** Where a new note goes, for who can add one. */
    addNote?: { url: string; method: 'post' };
    /** The button that opens a window for a new note, instead of addNote. */
    noteAction?: ReactNode;
    /** For its sales person. Anyone else only reads the quotations. */
    quote?: QuoteAction;
    /** Takes the place of the plain payments box on the overview. */
    money?: ReactNode;
    /** Takes the place of the plain payments tab. */
    payments?: ReactNode;
}) {
    const { reference, client } = inquiry;
    const files = progress.documents.flatMap((group) => group.files);
    const tabs: [InquiryTab, string, number | null][] = [
        ['overview', 'Overview', null],
        ['projects', 'Projects', inquiry.projects.length],
        ['quotations', 'Quotations', progress.quotations.length],
        // Once the client approved a quotation.
        ...(progress.payments
            ? [
                  [
                      'payments',
                      'Payments',
                      progress.payments.payments.length,
                  ] as [InquiryTab, string, number],
              ]
            : []),
        // Once the order reached the Installation Coordinator.
        ...(inquiry.installation
            ? [
                  [
                      'materials',
                      'Materials',
                      inquiry.installation.projects.flatMap(
                          (project) => project.supplies,
                      ).length,
                  ] as [InquiryTab, string, number],
              ]
            : []),
        ['documents', 'Documents', files.length],
        ['activity', 'Activity', history.length],
    ];
    const listUrl = toUrl(listHref ?? '');
    const pageUrl = toUrl(tabHref('overview') ?? '');
    const openTab = useRef<HTMLAnchorElement>(null);
    const open = tabs.find(([name]) => name === tab);

    useEffect(() => {
        // On a phone the open tab can be past the edge.
        openTab.current?.scrollIntoView({
            block: 'nearest',
            inline: 'nearest',
        });
    }, [tab]);

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Inquiries', href: listUrl },
                { title: reference, href: pageUrl },
            ],
        });
    }, [reference, listUrl, pageUrl]);

    const back = (label: string, className: string) => (
        <Link
            href={listHref}
            className={cn(
                'flex min-h-11 items-center gap-1.5 self-start text-xs font-bold tracking-[0.08em] uppercase',
                className,
            )}
        >
            <ChevronLeft aria-hidden={true} className="size-4" /> {label}
        </Link>
    );

    return (
        <>
            <Head title={`${open?.[1]}, ${reference}, ${inquiry.title}`} />
            {back('Inquiries', '-my-3 lg:hidden')}
            {back('Back to inquiries', '-mt-3 w-fit max-lg:hidden')}
            <PageHead
                title={reference}
                plain
                keepAction={keepActions}
                wideText={keepActions}
                badge={
                    <span className="flex flex-wrap gap-1.5">
                        {progress.badges.map((badge) => (
                            <Badge key={badge.label} {...badge} />
                        ))}
                    </span>
                }
                action={actions && <div className="flex gap-2">{actions}</div>}
            >
                {inquiry.title}, for {client.name}. Sent {progress.sent}.
            </PageHead>

            <div className="flex flex-col gap-3 lg:mb-6 lg:gap-4">
                <Facts facts={progress.facts} />
                <NextBar next={progress.next}>{nextActions}</NextBar>
            </div>

            <nav
                aria-label="Parts of the inquiry"
                className="-mx-4 flex gap-1 overflow-x-auto border-b border-neutral-200 px-4 lg:mx-0 lg:mb-6 lg:px-0"
            >
                {tabs.map(([name, label, count]) => (
                    <Link
                        key={name}
                        ref={name === tab ? openTab : undefined}
                        href={tabHref(name)}
                        preserveScroll
                        aria-current={name === tab ? 'page' : undefined}
                        className={cn(
                            'flex min-h-11 shrink-0 items-center gap-2 border-b-2 px-3.5 text-[15px] outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-inset',
                            name === tab
                                ? 'border-neutral-950 font-semibold'
                                : 'border-transparent',
                        )}
                    >
                        {label}
                        {count !== null && (
                            <span className="min-w-[22px] rounded-full bg-neutral-100 px-1.5 py-px text-center text-xs font-bold">
                                {count}
                            </span>
                        )}
                    </Link>
                ))}
            </nav>

            <section
                aria-label={open?.[1]}
                className="flex flex-col gap-5 lg:gap-6"
            >
                {tab === 'overview' && (
                    <InquiryOverview
                        inquiry={inquiry}
                        steps={progress.steps}
                        history={history}
                        tabHref={tabHref}
                        addNote={addNote}
                        noteAction={noteAction}
                        money={
                            money ??
                            (progress.payments && (
                                <MoneyPanel money={progress.payments} />
                            ))
                        }
                    />
                )}
                {tab === 'projects' && (
                    <InquiryProjects
                        projects={inquiry.projects}
                        files={files}
                    />
                )}
                {tab === 'quotations' && (
                    <InquiryQuotations
                        reference={reference}
                        progress={progress}
                        quote={quote}
                    />
                )}
                {tab === 'payments' &&
                    (payments ?? (
                        <PaymentsTab money={progress.payments} readOnly />
                    ))}
                {tab === 'materials' && (
                    <InquiryMaterials installation={inquiry.installation} />
                )}
                {tab === 'documents' && (
                    <InquiryDocuments groups={progress.documents} />
                )}
                {tab === 'activity' && (
                    <InquiryActivity history={history} kinds={histories} />
                )}
            </section>

            {bar && (
                <ActionBar>
                    <div className="flex gap-2">{bar}</div>
                </ActionBar>
            )}
        </>
    );
}

function Facts({ facts }: { facts: InquiryProgress['facts'] }) {
    return (
        <dl className="grid grid-cols-2 gap-px overflow-hidden rounded-md border border-neutral-200 bg-neutral-200 lg:grid-cols-4">
            {facts.map((fact) => (
                <div
                    key={fact.label}
                    className="min-w-0 bg-white px-3.5 py-3 lg:px-5 lg:py-3.5"
                >
                    <dt className="text-xs text-quiet">{fact.label}</dt>
                    <dd className="mt-0.5">
                        <span className="block text-base leading-snug font-bold break-words lg:text-lg">
                            {fact.value}
                        </span>
                        <span className="mt-0.5 flex flex-wrap items-center gap-1.5 text-[13px] text-quiet">
                            {fact.badge && <Badge {...fact.badge} />}
                            {fact.note}
                        </span>
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/** What happens next, with the buttons for it. */
function NextBar({
    next,
    children,
}: {
    next: InquiryProgress['next'];
    children: ReactNode;
}) {
    const Icon = next.tone === 'green' ? Check : Clock;

    return (
        <section
            aria-label="What happens next"
            className={cn(
                'flex min-h-[66px] flex-wrap items-center gap-x-3.5 gap-y-2.5 rounded-md border py-2.5 pr-2.5 pl-4 text-sm',
                tones[next.tone],
            )}
        >
            <Icon aria-hidden={true} className="size-[18px] shrink-0" />
            <p className="min-w-0 flex-[1_1_240px] break-words">
                <strong>{next.title}</strong> {next.text}
            </p>
            <div className="flex flex-wrap gap-2">{children}</div>
        </section>
    );
}
