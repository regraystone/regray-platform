import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Calendar,
    FileText,
    MessageCircleMore,
    Plus,
    Search,
    UserRound,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { AssignVisitForm } from '@/components/staff/assign-visit-form';
import { ClaimButton } from '@/components/staff/claim-button';
import { LeadActions, leadTones } from '@/components/staff/lead-actions';
import { Paging } from '@/components/staff/paging';
import { QualifyForm } from '@/components/staff/qualify-form';
import { Select } from '@/components/staff/select';
import {
    ActionBar,
    Badge,
    dialogClass,
    dialogTitleClass,
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    Panel,
    staffButton,
    thClass,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn, withQuery } from '@/lib/utils';
import { leads as leadsPage } from '@/routes/marketing';
import { create } from '@/routes/marketing/inquiries';
import type {
    LeadRow,
    Paging as PagingData,
    StaffOption,
    UnclaimedLead,
    VisitPerson,
    VisitRow,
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
    filters: { q: string; status: Tab };
    paging: PagingData;
    leads: LeadRow[];
    qualify: ToQualify | null;
    salesPeople: StaffOption[];
    draftsmen: StaffOption[];
    visitsToAssign: (VisitRow & { people: VisitPerson[] })[];
};

const sourceIcons: Record<string, typeof Calendar> = {
    chat: MessageCircleMore,
    form: FileText,
    showroom: Calendar,
};

const statuses: [Tab, string][] = [
    ['mine', 'Claimed'],
    ['qualified', 'Qualified'],
    ['lost', 'Lost'],
];

const emptyText: Record<Tab, string> = {
    mine: 'You have no open leads. Claim one above, or record an inquiry.',
    qualified: 'No qualified leads yet.',
    lost: 'No lost leads.',
};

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
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (!next) {
                    router.get(
                        withQuery(url, { inquiry: null }),
                        {},
                        { preserveScroll: true, replace: true },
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
        </Dialog>
    );
}

export default function Leads({
    unclaimed,
    filters,
    paging,
    leads,
    qualify,
    salesPeople,
    draftsmen,
    visitsToAssign,
}: Props) {
    const tab = filters.status;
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
                        <div className="flex flex-col gap-4 lg:grid lg:grid-cols-[2fr_1fr]">
                            <div className="relative lg:self-end">
                                <Search
                                    aria-hidden={true}
                                    className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2"
                                />
                                <input
                                    type="search"
                                    value={search}
                                    placeholder="Search by client or inquiry number"
                                    aria-label="Search your leads"
                                    onChange={(event) => {
                                        const q = event.target.value;
                                        setSearch(q);
                                        clearTimeout(timer.current);
                                        timer.current = setTimeout(
                                            () => filter({ q }),
                                            300,
                                        );
                                    }}
                                    className={cn(inputClass, 'pl-10')}
                                />
                            </div>
                            <Field id="lead-status" label="Status">
                                <Select
                                    id="lead-status"
                                    value={tab}
                                    onChange={(event) =>
                                        filter({
                                            status: event.target.value as Tab,
                                        })
                                    }
                                >
                                    {statuses.map(([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                        </div>

                        <div
                            id="leads"
                            className="mt-5 hidden scroll-mt-20 rounded-md border border-neutral-200 empty:hidden lg:block"
                        >
                            {leads.length > 0 && (
                                <table className="w-full table-fixed border-collapse [&_td:first-child]:pl-5 [&_td:last-child]:pr-5 [&_th:first-child]:pl-5 [&_th:last-child]:pr-5">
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
                                                className={cn(
                                                    thClass,
                                                    'w-[13%]',
                                                )}
                                            >
                                                Source
                                            </th>
                                            <th
                                                scope="col"
                                                className={cn(
                                                    thClass,
                                                    'w-[13%]',
                                                )}
                                            >
                                                Status
                                            </th>
                                            <th
                                                scope="col"
                                                className={cn(
                                                    thClass,
                                                    'w-[15%]',
                                                )}
                                            >
                                                {tab === 'mine'
                                                    ? 'Next step'
                                                    : 'Inquiry status'}
                                            </th>
                                            <th
                                                scope="col"
                                                className={cn(
                                                    thClass,
                                                    'w-[13%] text-right',
                                                )}
                                            >
                                                Actions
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
                                                                {
                                                                    lead.inquiry
                                                                        .reference
                                                                }
                                                            </p>
                                                            <p className="truncate text-[13px] text-quiet">
                                                                {
                                                                    lead.inquiry
                                                                        .title
                                                                }
                                                            </p>
                                                        </>
                                                    ) : (
                                                        <p className="text-quiet">
                                                            No inquiry yet
                                                        </p>
                                                    )}
                                                </td>
                                                <td className="p-3">
                                                    {lead.source}
                                                </td>
                                                <td className="p-3">
                                                    <Badge
                                                        label={lead.status}
                                                        tone={
                                                            leadTones[
                                                                lead.status
                                                            ]
                                                        }
                                                    />
                                                </td>
                                                <td className="p-3">
                                                    {lead.next.label}
                                                </td>
                                                <td className="p-3">
                                                    <div className="flex justify-end">
                                                        <LeadActions
                                                            lead={lead}
                                                        />
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </div>
                        {leads.length === 0 && (
                            <div className="mt-3 rounded-md border border-neutral-200 lg:mt-5">
                                <EmptyRow>
                                    {filters.q
                                        ? 'No lead matches. Try another search or status.'
                                        : emptyText[tab]}
                                </EmptyRow>
                            </div>
                        )}
                        <div className="hidden lg:block">
                            <Paging paging={paging} list="leads" />
                        </div>
                    </div>
                </div>

                {tab === 'mine' && (
                    <div className="contents lg:flex lg:items-start lg:gap-6">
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
                    <div
                        id="leads-phone"
                        className="scroll-mt-20 rounded-md border border-neutral-200 lg:hidden"
                    >
                        <ul className="divide-y divide-neutral-200">
                            {leads.map((lead) => (
                                <li key={lead.id} className="flex items-start">
                                    <LeadActions lead={lead}>
                                        <span className="block font-semibold">
                                            {lead.name}
                                        </span>
                                        <span className="block text-[13px] text-quiet">
                                            {lead.inquiry
                                                ? `${lead.inquiry.reference}, ${lead.inquiry.title}`
                                                : `${lead.source}, no inquiry yet`}
                                        </span>
                                        <span className="mt-2 block">
                                            <Badge
                                                label={lead.status}
                                                tone={leadTones[lead.status]}
                                            />
                                        </span>
                                    </LeadActions>
                                </li>
                            ))}
                        </ul>
                        <Paging paging={paging} list="leads-phone" />
                    </div>
                )}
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
