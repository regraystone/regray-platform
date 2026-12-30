import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Calendar,
    FileText,
    MessageCircleMore,
    Plus,
    UserRound,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { LeaveDialog } from '@/components/staff/confirm-dialog';
import {
    actionCard,
    AssignVisitCard,
} from '@/components/staff/assign-visit-form';
import { ClaimButton } from '@/components/staff/claim-button';
import { InquiryFilters, Options } from '@/components/staff/inquiry-table';
import { LeadActions, leadTones } from '@/components/staff/lead-actions';
import { Paging } from '@/components/staff/paging';
import { QualifyForm } from '@/components/staff/qualify-form';
import {
    ActionBar,
    Badge,
    dialogClass,
    dialogTitleClass,
    EmptyRow,
    PageHead,
    staffButton,
    thClass,
} from '@/components/staff/ui';
import {
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn, withQuery } from '@/lib/utils';
import { leads as leadsPage } from '@/routes/marketing';
import { create } from '@/routes/marketing/inquiries';
import type {
    LeadRow,
    Option,
    Paging as PagingData,
    StaffOption,
    UnclaimedLead,
    VisitToAssign,
} from '@/types/marketing';

type Tab = 'mine' | 'qualified' | 'lost';

type ToQualify = {
    reference: string;
    title: string;
    client: string;
    has_account: boolean;
    asked: boolean;
};

type Props = {
    unclaimed: UnclaimedLead[];
    filters: { q: string; status: Tab; sort: string };
    sorts: Option[];
    paging: PagingData;
    leads: LeadRow[];
    qualify: ToQualify | null;
    salesPeople: StaffOption[];
    draftsmen: StaffOption[];
    visitsToAssign: VisitToAssign[];
    /** Whom a lead can move to. Null for Marketing, who sees only their own leads. */
    owners: { id: number; name: string }[] | null;
};

const sourceIcons: Record<string, typeof Calendar> = {
    chat: MessageCircleMore,
    form: FileText,
    showroom: Calendar,
};

const statuses: Option[] = [
    { value: 'mine', label: 'Claimed' },
    { value: 'qualified', label: 'Qualified' },
    { value: 'lost', label: 'Lost' },
];

/** The columns and their widths. Inquiry takes what is left. */
const columns: [string, string][] = [
    ['Client', 'w-[26%]'],
    ['Inquiry', ''],
    ['Claimed on', 'w-[18%]'],
    ['Status', 'w-[14%]'],
    ['Actions', 'w-[14%]'],
];

const allColumns = columns.map(([name, width]): [string, string] => [
    name === 'Claimed on' ? 'Lead owner' : name,
    width,
]);

const emptyText: Record<Tab, string> = {
    mine: 'You have no open leads. Claim a new one, or record an inquiry.',
    qualified: 'No qualified leads yet.',
    lost: 'No lost leads.',
};

/** A lead that nobody owns yet. */
function LeadCard({ lead }: { lead: UnclaimedLead }) {
    const Icon = sourceIcons[lead.source] ?? UserRound;

    return (
        <li className={actionCard}>
            <div className="flex items-center justify-between gap-2">
                <Badge label="To claim" tone="amber" />
                <p className="flex items-center gap-1.5 text-[13px] font-semibold">
                    <Icon aria-hidden={true} className="size-4" />
                    {lead.label}
                </p>
            </div>
            <div>
                <h3 className="font-sans font-semibold">{lead.name}</h3>
                <p className="text-[13px] text-quiet">New lead, {lead.since}</p>
            </div>
            <div className="flex-1">
                <p className="line-clamp-3">{lead.detail}</p>
            </div>
            <ClaimButton
                leadId={lead.id}
                name={lead.name}
                size="tap"
                className="w-full"
            />
        </li>
    );
}

/** Opened by a lead's Qualify. Closing it takes the inquiry out of the address. */
function QualifyDialog({
    qualify,
    salesPeople,
    draftsmen,
}: {
    qualify: ToQualify;
    salesPeople: StaffOption[];
    draftsmen: StaffOption[];
}) {
    const { url } = usePage();
    const [open, setOpen] = useState(true);

    return (
        <LeaveDialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (!next) {
                    router.get(
                        withQuery(url, { inquiry: null }),
                        {},
                        {
                            preserveState: true,
                            preserveScroll: true,
                            replace: true,
                        },
                    );
                }
            }}
        >
            <DialogContent className={cn(dialogClass, 'sm:max-w-[560px]')}>
                <div className="flex flex-col gap-1.5">
                    <DialogTitle className={dialogTitleClass}>
                        Qualify {qualify.reference} for {qualify.client}
                    </DialogTitle>
                    <DialogDescription className="text-sm text-quiet">
                        {qualify.title}
                    </DialogDescription>
                </div>
                <QualifyForm
                    reference={qualify.reference}
                    hasAccount={qualify.has_account}
                    salesPeople={salesPeople}
                    draftsmen={draftsmen}
                />
            </DialogContent>
        </LeaveDialog>
    );
}

export default function Leads({
    unclaimed,
    filters,
    sorts,
    paging,
    leads,
    qualify,
    salesPeople,
    draftsmen,
    visitsToAssign,
    owners,
}: Props) {
    const tab = filters.status;
    const waiting = visitsToAssign.length + unclaimed.length;
    const [search, setSearch] = useState(filters.q);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const filter = (changes: Partial<typeof filters>) => {
        const next = { ...filters, q: search, ...changes };

        router.get(
            leadsPage({
                query: {
                    ...(next.q ? { q: next.q } : {}),
                    ...(next.status === 'mine' ? {} : { status: next.status }),
                    ...(next.sort === sorts[0]?.value
                        ? {}
                        : { sort: next.sort }),
                },
            }).url,
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const record = (
        <>
            <Plus aria-hidden={true} className="size-4" />
            Record an inquiry
        </>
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
                {owners
                    ? 'Claim new leads, and move a lead to another owner.'
                    : 'Claim new leads, and give each showroom visit a sales person.'}
            </PageHead>

            {waiting > 0 && (
                <section
                    aria-labelledby="needs-action"
                    className="flex flex-col gap-3 lg:mb-9 lg:gap-4"
                >
                    <div className="flex min-h-7 flex-wrap items-center gap-2.5">
                        <h2
                            id="needs-action"
                            className="text-lg font-semibold tracking-[-0.02em] lg:text-xl"
                        >
                            Needs action
                        </h2>
                        {visitsToAssign.length > 0 && (
                            <Badge
                                label={`${visitsToAssign.length} to assign`}
                                tone="violet"
                            />
                        )}
                        {unclaimed.length > 0 && (
                            <Badge
                                label={`${unclaimed.length} to claim`}
                                tone="amber"
                            />
                        )}
                    </div>
                    <ul className="grid gap-3 lg:grid-cols-[repeat(auto-fill,minmax(250px,1fr))]">
                        {visitsToAssign.map((visit) => (
                            <AssignVisitCard key={visit.id} visit={visit} />
                        ))}
                        {unclaimed.map((lead) => (
                            <LeadCard key={lead.id} lead={lead} />
                        ))}
                    </ul>
                </section>
            )}

            <section
                aria-labelledby="claimed"
                className="flex flex-col gap-3 lg:gap-0"
            >
                <h2
                    id="claimed"
                    className="text-lg font-semibold tracking-[-0.02em] lg:mb-6 lg:text-xl"
                >
                    {owners ? 'Every lead' : 'Claimed by you'}
                </h2>
                <InquiryFilters
                    label={owners ? 'Search leads' : 'Search your leads'}
                    search={search}
                    onSearch={(q) => {
                        setSearch(q);
                        clearTimeout(timer.current);
                        timer.current = setTimeout(() => filter({ q }), 300);
                    }}
                    status={tab}
                    onStatus={(status) => filter({ status: status as Tab })}
                    statuses={<Options options={statuses} />}
                    allLabel={null}
                    sort={filters.sort}
                    sorts={sorts}
                    onSort={(sort) => filter({ sort })}
                />
                <div
                    id="leads"
                    className="scroll-mt-20 rounded-md border border-neutral-200"
                >
                    {leads.length === 0 ? (
                        <EmptyRow>
                            {filters.q
                                ? 'No lead matches. Try another search or status.'
                                : owners && tab === 'mine'
                                  ? 'No open leads.'
                                  : emptyText[tab]}
                        </EmptyRow>
                    ) : (
                        <>
                            <table className="hidden w-full table-fixed border-collapse lg:table">
                                <thead>
                                    <tr className="border-b border-neutral-200">
                                        {(owners ? allColumns : columns).map(
                                            ([name, width]) => (
                                                <th
                                                    key={name}
                                                    scope="col"
                                                    className={cn(
                                                        thClass,
                                                        'first:pl-5 last:pr-5 last:text-right',
                                                        width,
                                                    )}
                                                >
                                                    {name}
                                                </th>
                                            ),
                                        )}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-neutral-200">
                                    {leads.map((lead) => (
                                        <tr key={lead.id}>
                                            <th
                                                scope="row"
                                                className="truncate py-3 pr-3 pl-5 text-left font-semibold"
                                            >
                                                {lead.name}
                                            </th>
                                            <td className="p-3">
                                                {lead.inquiry ? (
                                                    <>
                                                        <p className="font-semibold">
                                                            {
                                                                lead.inquiry
                                                                    .reference
                                                            }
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
                                            <td className="p-3">
                                                {owners ? (
                                                    <>
                                                        <p className="truncate font-semibold">
                                                            {lead.view.owner}
                                                        </p>
                                                        <p className="truncate text-[13px] text-quiet">
                                                            Claimed{' '}
                                                            {lead.claimed}
                                                        </p>
                                                    </>
                                                ) : (
                                                    lead.claimed
                                                )}
                                            </td>
                                            <td className="p-3">
                                                <Badge
                                                    label={lead.status}
                                                    tone={
                                                        leadTones[lead.status]
                                                    }
                                                />
                                            </td>
                                            <td className="py-3 pr-5 pl-3">
                                                <div className="flex justify-end">
                                                    <LeadActions
                                                        lead={lead}
                                                        owners={owners}
                                                    />
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            <ul className="divide-y divide-neutral-200 lg:hidden">
                                {leads.map((lead) => (
                                    <li
                                        key={lead.id}
                                        className="flex items-start"
                                    >
                                        <LeadActions
                                            lead={lead}
                                            owners={owners}
                                        >
                                            <span className="block font-semibold">
                                                {lead.name}
                                            </span>
                                            <span className="block text-[13px] text-quiet">
                                                {lead.inquiry
                                                    ? `${lead.inquiry.reference}, ${lead.inquiry.title}`
                                                    : 'No inquiry yet'}
                                            </span>
                                            <span className="block text-[13px] text-quiet">
                                                {owners &&
                                                    `Lead of ${lead.view.owner}, `}
                                                {owners ? 'claimed' : 'Claimed'}{' '}
                                                on {lead.claimed}
                                            </span>
                                            <span className="mt-2 block">
                                                <Badge
                                                    label={lead.status}
                                                    tone={
                                                        leadTones[lead.status]
                                                    }
                                                />
                                            </span>
                                        </LeadActions>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </div>
                <div className="lg:[&>nav]:px-0">
                    <Paging paging={paging} list="leads" />
                </div>
            </section>

            {tab === 'mine' && qualify?.asked && (
                <QualifyDialog
                    key={qualify.reference}
                    qualify={qualify}
                    salesPeople={salesPeople}
                    draftsmen={draftsmen}
                />
            )}

            <ActionBar>
                <Link href={create()} className={staffButton({ size: 'bar' })}>
                    {record}
                </Link>
            </ActionBar>
        </>
    );
}

Leads.layout = { breadcrumbs: [{ title: 'Leads', href: leadsPage() }] };
