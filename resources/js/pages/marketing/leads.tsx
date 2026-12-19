import { Head, Link } from '@inertiajs/react';
import {
    Calendar,
    FileText,
    MessageCircleMore,
    Plus,
    UserRound,
} from 'lucide-react';
import { useEffect } from 'react';
import { AssignVisitForm } from '@/components/staff/assign-visit-form';
import { ClaimButton } from '@/components/staff/claim-button';
import { QualifyForm } from '@/components/staff/qualify-form';
import { ShowMore } from '@/components/staff/show-more';
import {
    ActionBar,
    Badge,
    EmptyRow,
    PageHead,
    Panel,
    staffButton,
    tabClass,
    TabCount,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { leads as leadsPage } from '@/routes/marketing';
import { create } from '@/routes/marketing/inquiries';
import type {
    LeadRow,
    StaffOption,
    Tone,
    UnclaimedLead,
    VisitPerson,
    VisitRow,
} from '@/types/marketing';

type Tab = 'mine' | 'qualified' | 'lost';

type Props = {
    unclaimed: UnclaimedLead[];
    tab: Tab;
    counts: Record<Tab, number>;
    leads: LeadRow[];
    qualify: {
        reference: string;
        title: string;
        client: string;
        has_account: boolean;
        asked: boolean;
    } | null;
    salesPeople: StaffOption[];
    draftsmen: StaffOption[];
    visitsToAssign: (VisitRow & { people: VisitPerson[] })[];
};

const sourceIcons: Record<string, typeof Calendar> = {
    chat: MessageCircleMore,
    form: FileText,
    showroom: Calendar,
};

const statusTones: Record<LeadRow['status'], Tone> = {
    unclaimed: 'amber',
    claimed: 'blue',
    qualified: 'green',
    lost: 'rose',
};

const tabs: [Tab, string][] = [
    ['mine', 'My leads'],
    ['qualified', 'Qualified'],
    ['lost', 'Lost'],
];

const emptyText: Record<Tab, string> = {
    mine: 'You have no open leads. Claim one above, or record an inquiry.',
    qualified: 'No qualified leads yet.',
    lost: 'No lost leads.',
};

export default function Leads({
    unclaimed,
    tab,
    counts,
    leads,
    qualify,
    salesPeople,
    draftsmen,
    visitsToAssign,
}: Props) {
    const showQualify = tab === 'mine' && qualify !== null;
    const asked = qualify?.asked ? qualify.reference : null;

    useEffect(() => {
        if (asked) {
            document
                .getElementById('qualify')
                ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }, [asked]);

    const record = (
        <>
            <Plus aria-hidden={true} className="size-4" />
            Record an inquiry
        </>
    );

    const action = (lead: LeadRow) => (
        <Link
            href={lead.next.url}
            preserveScroll={lead.next.kind === 'decide'}
            className={staffButton({
                variant: lead.next.kind === 'decide' ? 'solid' : 'outline',
                size: 'small',
                className:
                    'max-lg:min-h-11 max-lg:border-neutral-300 max-lg:bg-white max-lg:text-neutral-950',
            })}
        >
            {lead.next.action}
            <span className="sr-only">, {lead.name}</span>
        </Link>
    );

    return (
        <>
            <Head title="Leads" />
            <PageHead
                title="Leads"
                action={
                    <Link href={create()} className={staffButton()}>
                        {record}
                    </Link>
                }
            >
                Claim a new lead to become its owner.
                <span className="hidden lg:inline">
                    {' '}
                    After that, only you can qualify it or book for the client.
                </span>
            </PageHead>

            <section
                aria-labelledby="unclaimed"
                className="flex flex-col gap-3 lg:gap-4"
            >
                <div className="flex min-h-7 items-center gap-2.5 max-lg:justify-between">
                    <h2
                        id="unclaimed"
                        className="text-lg font-semibold tracking-[-0.02em] lg:text-xl"
                    >
                        Unclaimed
                    </h2>
                    {unclaimed.length > 0 && (
                        <Badge
                            label={`${unclaimed.length} waiting`}
                            tone="amber"
                        />
                    )}
                </div>
                {unclaimed.length === 0 ? (
                    <div className="rounded-md border border-neutral-200">
                        <EmptyRow>
                            Every lead has an owner. New ones show here at once.
                        </EmptyRow>
                    </div>
                ) : (
                    <ul className="max-lg:divide-y max-lg:divide-neutral-200 max-lg:rounded-md max-lg:border max-lg:border-neutral-200 lg:grid lg:grid-cols-[repeat(auto-fill,minmax(240px,1fr))] lg:gap-4">
                        {unclaimed.map((lead) => {
                            const Icon = sourceIcons[lead.source] ?? UserRound;

                            return (
                                <li
                                    key={lead.id}
                                    className="flex flex-col gap-3 p-4 lg:rounded-md lg:border lg:border-neutral-200 lg:px-5 lg:py-[18px]"
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <h3 className="font-sans font-semibold">
                                                {lead.name}
                                            </h3>
                                            <p className="text-[13px] text-quiet">
                                                {lead.since}
                                            </p>
                                        </div>
                                        <p className="flex shrink-0 items-center gap-1.5 text-[13px] font-semibold">
                                            <Icon
                                                aria-hidden={true}
                                                className="size-4"
                                            />
                                            {lead.label}
                                        </p>
                                    </div>
                                    <p className="line-clamp-3 flex-1">
                                        {lead.detail}
                                    </p>
                                    <ClaimButton
                                        leadId={lead.id}
                                        name={lead.name}
                                        size="tap"
                                        className="w-full max-lg:border-neutral-300 max-lg:bg-white max-lg:text-neutral-950"
                                    />
                                </li>
                            );
                        })}
                    </ul>
                )}
            </section>

            <section
                aria-label="Claimed by you"
                className="flex flex-col gap-3 lg:mt-9 lg:gap-9"
            >
                <div className="lg:contents">
                    <h2 className="mb-3 text-lg font-semibold tracking-[-0.02em] lg:sr-only">
                        Claimed by you
                    </h2>
                    <div className="max-lg:order-none">
                        <nav
                            aria-label="Your leads"
                            className="flex gap-2 overflow-x-auto lg:gap-1 lg:border-b lg:border-neutral-200"
                        >
                            {tabs.map(([key, label]) => (
                                <Link
                                    key={key}
                                    href={leadsPage({
                                        query:
                                            key === 'mine' ? {} : { tab: key },
                                    })}
                                    preserveScroll
                                    preserveState
                                    aria-current={
                                        tab === key ? 'page' : undefined
                                    }
                                    className={tabClass(tab === key)}
                                >
                                    {label}
                                    <TabCount count={counts[key]} />
                                </Link>
                            ))}
                        </nav>

                        <table className="mt-5 hidden w-full table-fixed border-collapse lg:table">
                            <thead>
                                <tr className="border-b border-neutral-200">
                                    <th scope="col" className={thClass}>
                                        Client
                                    </th>
                                    <th scope="col" className={thClass}>
                                        Inquiry
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[13%]')}
                                    >
                                        Source
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[13%]')}
                                    >
                                        Status
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[15%]')}
                                    >
                                        {tab === 'mine'
                                            ? 'Next step'
                                            : 'Inquiry status'}
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[11%]')}
                                    >
                                        <span className="sr-only">Action</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {leads.map((lead) => (
                                    <tr key={lead.id}>
                                        <td className="p-3">
                                            <p className="truncate font-semibold">
                                                {lead.name}
                                            </p>
                                            <p className="text-[13px] text-quiet">
                                                {lead.claimed}
                                            </p>
                                        </td>
                                        <td className="p-3">
                                            {lead.inquiry ? (
                                                <>
                                                    <p className="font-semibold">
                                                        {lead.inquiry.reference}
                                                    </p>
                                                    <p className="truncate text-[13px] text-quiet">
                                                        {lead.inquiry.title}
                                                    </p>
                                                </>
                                            ) : (
                                                <p className="text-quiet">
                                                    No inquiry yet
                                                </p>
                                            )}
                                        </td>
                                        <td className="p-3">{lead.source}</td>
                                        <td className="p-3">
                                            <Badge
                                                label={lead.status}
                                                tone={statusTones[lead.status]}
                                            />
                                        </td>
                                        <td className="p-3">
                                            {lead.next.label}
                                        </td>
                                        <td className="p-3 text-right">
                                            {action(lead)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {leads.length === 0 && (
                            <div className="max-lg:mt-3 max-lg:rounded-md max-lg:border max-lg:border-neutral-200">
                                <EmptyRow>{emptyText[tab]}</EmptyRow>
                            </div>
                        )}
                        <div className="hidden lg:block">
                            <ShowMore
                                shown={leads.length}
                                total={counts[tab]}
                            />
                        </div>
                    </div>
                </div>

                {tab === 'mine' && (
                    <div className="contents lg:flex lg:items-start lg:gap-6">
                        {showQualify && (
                            <section
                                id="qualify"
                                aria-labelledby="qualify-title"
                                className="scroll-mt-20 rounded-md border-2 border-neutral-900 p-4 lg:min-w-0 lg:flex-1 lg:border lg:border-neutral-200 lg:p-0"
                            >
                                <div className="mb-3 flex items-center justify-between gap-3 lg:mb-0 lg:min-h-[54px] lg:border-b lg:border-neutral-200 lg:px-5">
                                    <h2
                                        id="qualify-title"
                                        className="hidden text-base font-semibold lg:block"
                                    >
                                        Qualify {qualify.reference} for{' '}
                                        {qualify.client}
                                    </h2>
                                    <div className="lg:hidden">
                                        <p className="font-semibold">
                                            {qualify.client}
                                        </p>
                                        <p className="text-[13px] text-quiet">
                                            {qualify.reference}, {qualify.title}
                                        </p>
                                    </div>
                                    <span className="lg:hidden">
                                        <Badge label="Claimed" tone="blue" />
                                    </span>
                                </div>
                                <div className="lg:p-5">
                                    <QualifyForm
                                        key={qualify.reference}
                                        reference={qualify.reference}
                                        hasAccount={qualify.has_account}
                                        salesPeople={salesPeople}
                                        draftsmen={draftsmen}
                                    />
                                </div>
                            </section>
                        )}
                        {visitsToAssign.length > 0 && (
                            <Panel
                                title="Showroom visits to assign"
                                className="max-lg:order-1 max-lg:mt-3 lg:w-[300px] lg:shrink-0"
                                bodyClassName="divide-y divide-neutral-200"
                            >
                                {visitsToAssign.map((visit) => (
                                    <AssignVisitForm
                                        key={visit.id}
                                        visit={visit}
                                    />
                                ))}
                            </Panel>
                        )}
                    </div>
                )}

                {leads.length > 0 && (
                    <div className="rounded-md border border-neutral-200 lg:hidden">
                        <ul className="divide-y divide-neutral-200">
                            {leads
                                .filter(
                                    (lead) =>
                                        !showQualify ||
                                        lead.inquiry?.reference !==
                                            qualify.reference,
                                )
                                .map((lead) => (
                                    <li
                                        key={lead.id}
                                        className="flex items-center justify-between gap-3 p-4 py-3.5"
                                    >
                                        <div className="min-w-0">
                                            <p className="font-semibold">
                                                {lead.name}
                                            </p>
                                            <p className="text-[13px] text-quiet">
                                                {lead.inquiry
                                                    ? `${lead.inquiry.reference}, ${lead.inquiry.title}`
                                                    : `${lead.source}, no inquiry yet`}
                                            </p>
                                        </div>
                                        {action(lead)}
                                    </li>
                                ))}
                        </ul>
                        <ShowMore shown={leads.length} total={counts[tab]} />
                    </div>
                )}
            </section>

            <ActionBar>
                <Link href={create()} className={staffButton({ size: 'bar' })}>
                    {record}
                </Link>
            </ActionBar>
        </>
    );
}

Leads.layout = { breadcrumbs: [{ title: 'Leads', href: leadsPage() }] };
