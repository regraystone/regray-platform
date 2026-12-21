import { Head, Link, setLayoutProps } from '@inertiajs/react';
import {
    CalendarPlus,
    Check,
    ChevronLeft,
    Clock,
    MessageCircleMore,
    Pencil,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { InquiryActivity } from '@/components/staff/inquiry-activity';
import { InquiryDocuments } from '@/components/staff/inquiry-documents';
import { InquiryOverview } from '@/components/staff/inquiry-overview';
import { InquiryProjects } from '@/components/staff/inquiry-projects';
import { InquiryQuotations } from '@/components/staff/inquiry-quotations';
import { QuoteButton } from '@/components/staff/quote-button';
import { StatusDialog } from '@/components/staff/status-dialog';
import {
    ActionBar,
    Badge,
    PageHead,
    staffButton,
    StaffButton,
} from '@/components/staff/ui';
import { WithdrawButton } from '@/components/staff/withdraw-button';
import { cn } from '@/lib/utils';
import { inquiries, visits } from '@/routes/sales';
import { show } from '@/routes/sales/inquiries';
import { inbox } from '@/routes/staff';
import { edit } from '@/routes/staff/inquiries';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { SalesInquiry } from '@/types/sales';

type Tab = 'overview' | 'projects' | 'quotations' | 'documents' | 'activity';

type Props = {
    tab: Tab;
    inquiry: InquiryDetail;
    sales: SalesInquiry;
    can: { edit: boolean; note: boolean };
    history: HistoryEntry[];
    histories: Record<string, string>;
};

const tones: Record<SalesInquiry['next']['tone'], string> = {
    amber: 'border-amber-200 bg-amber-50 text-amber-800',
    rose: 'border-rose-200 bg-rose-50 text-rose-800',
    slate: 'border-slate-200 bg-slate-50 text-slate-700',
    green: 'border-emerald-200 bg-emerald-50 text-emerald-800',
};

export default function InquiryPage({
    tab,
    inquiry,
    sales,
    can,
    history,
    histories,
}: Props) {
    const { reference, client } = inquiry;
    const files = sales.documents.flatMap((group) => group.files);
    const tabs: [Tab, string, number | null][] = [
        ['overview', 'Overview', null],
        ['projects', 'Projects', inquiry.projects.length],
        ['quotations', 'Quotations', sales.quotations.length],
        ['documents', 'Documents', files.length],
        ['activity', 'Activity', history.length],
    ];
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
                { title: 'Inquiries', href: inquiries() },
                { title: reference, href: show(reference) },
            ],
        });
    }, [reference]);

    const back = (label: string, className: string) => (
        <Link
            href={inquiries()}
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
                badge={
                    <span className="flex flex-wrap gap-1.5">
                        {sales.update.badges.map((badge) => (
                            <Badge key={badge.label} {...badge} />
                        ))}
                    </span>
                }
                action={
                    <div className="flex gap-2">
                        {inquiry.group_chat_id !== null && (
                            <Link
                                href={inbox({
                                    query: { chat: inquiry.group_chat_id },
                                })}
                                className={staffButton({ variant: 'outline' })}
                            >
                                <MessageCircleMore
                                    aria-hidden={true}
                                    className="size-4"
                                />
                                Open chat
                            </Link>
                        )}
                        {can.edit && (
                            <Link
                                href={edit(reference)}
                                className={staffButton({ variant: 'outline' })}
                            >
                                <Pencil aria-hidden={true} className="size-4" />
                                Edit details
                            </Link>
                        )}
                        <StatusButton inquiry={inquiry} sales={sales} />
                    </div>
                }
            >
                {inquiry.title}, for {client.name}. Sent {sales.sent}.
            </PageHead>

            <div className="flex flex-col gap-3 lg:mb-6 lg:gap-4">
                <Facts facts={sales.facts} />
                <NextBar reference={reference} sales={sales} />
            </div>

            <nav
                aria-label="Parts of the inquiry"
                className="-mx-4 flex gap-1 overflow-x-auto border-b border-neutral-200 px-4 lg:mx-0 lg:mb-6 lg:px-0"
            >
                {tabs.map(([name, label, count]) => (
                    <Link
                        key={name}
                        ref={name === tab ? openTab : undefined}
                        href={show(
                            reference,
                            name === 'overview' ? {} : { query: { tab: name } },
                        )}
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
                        steps={sales.steps}
                        history={history}
                        canNote={can.note}
                    />
                )}
                {tab === 'projects' && (
                    <InquiryProjects
                        projects={inquiry.projects}
                        files={files}
                    />
                )}
                {tab === 'quotations' && (
                    <InquiryQuotations reference={reference} sales={sales} />
                )}
                {tab === 'documents' && (
                    <InquiryDocuments groups={sales.documents} />
                )}
                {tab === 'activity' && (
                    <InquiryActivity history={history} kinds={histories} />
                )}
            </section>

            <ActionBar>
                <div className="flex gap-2">
                    <StatusButton
                        inquiry={inquiry}
                        sales={sales}
                        className="min-h-12 flex-1"
                    />
                    {can.edit && (
                        <Link
                            href={edit(reference)}
                            aria-label="Edit details"
                            className={staffButton({
                                variant: 'outline',
                                className: 'min-h-12 px-4',
                            })}
                        >
                            <Pencil aria-hidden={true} className="size-4" />
                        </Link>
                    )}
                    {inquiry.group_chat_id !== null && (
                        <Link
                            href={inbox({
                                query: { chat: inquiry.group_chat_id },
                            })}
                            aria-label="Open chat"
                            className={staffButton({
                                variant: 'outline',
                                className: 'min-h-12 px-4',
                            })}
                        >
                            <MessageCircleMore
                                aria-hidden={true}
                                className="size-4"
                            />
                        </Link>
                    )}
                </div>
            </ActionBar>
        </>
    );
}

function StatusButton({
    inquiry,
    sales,
    className,
}: {
    inquiry: InquiryDetail;
    sales: SalesInquiry;
    className?: string;
}) {
    const [open, setOpen] = useState(false);

    return (
        <StatusDialog
            reference={inquiry.reference}
            client={inquiry.client.name}
            update={sales.update}
            open={open}
            onOpenChange={setOpen}
            trigger={
                <StaffButton className={className}>Update status</StaffButton>
            }
        />
    );
}

function Facts({ facts }: { facts: SalesInquiry['facts'] }) {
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
    reference,
    sales,
}: {
    reference: string;
    sales: SalesInquiry;
}) {
    const { next, quote, quotations, can_visit } = sales;
    const latest = quotations[0];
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
            <div className="flex flex-wrap gap-2">
                {next.visit && (
                    <Link
                        href={visits({ query: { site: next.visit.id } })}
                        className={staffButton({
                            variant: next.mine ? 'solid' : 'outline',
                            size: 'tap',
                        })}
                    >
                        {next.visit.label}
                    </Link>
                )}
                {can_visit && (
                    <Link
                        href={visits({ query: { book: reference } })}
                        className={staffButton({
                            variant: 'outline',
                            size: 'tap',
                        })}
                    >
                        <CalendarPlus aria-hidden={true} className="size-4" />
                        Book a site visit
                    </Link>
                )}
                {!quote.blocked && (
                    <QuoteButton
                        reference={reference}
                        quote={quote}
                        variant={next.mine && !next.visit ? 'solid' : 'outline'}
                    />
                )}
                {latest?.withdraw && (
                    <WithdrawButton
                        reference={reference}
                        revision={latest.revision}
                        note={latest.withdraw}
                    />
                )}
            </div>
        </section>
    );
}
