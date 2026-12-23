import { Head, Link, router } from '@inertiajs/react';
import {
    Bell,
    Calendar,
    Check,
    FilePlus,
    MessageCircleMore,
    Pencil,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ClaimButton } from '@/components/staff/claim-button';
import { ViewInquiry } from '@/components/staff/inquiry-menu';
import {
    InquiryFilters,
    InquiryTable,
    Options,
} from '@/components/staff/inquiry-table';
import { MarkLost } from '@/components/staff/lead-actions';
import { Paging } from '@/components/staff/paging';
import { dangerItem, RowMenu } from '@/components/staff/row-actions';
import { ActionBar, PageHead, staffButton } from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { inquiries as inquiriesPage, leads } from '@/routes/marketing';
import { create, show } from '@/routes/marketing/inquiries';
import { create as bookVisit } from '@/routes/marketing/visits';
import { inbox } from '@/routes/staff';
import { edit } from '@/routes/staff/inquiries';
import type {
    Option,
    Paging as PagingData,
    UnclaimedLead,
} from '@/types/marketing';
import type { ListedInquiry } from '@/types/sales';

type Row = ListedInquiry & {
    can_qualify: boolean;
    can_edit: boolean;
    client_id: number;
    chat_id: number | null;
};

type Filters = { q: string; status: string | null; sort: string };

type Props = {
    unclaimed: (UnclaimedLead & { reference: string })[];
    filters: Filters;
    statuses: Option[];
    sorts: Option[];
    paging: PagingData;
    inquiries: Row[];
};

export default function Inquiries({
    unclaimed,
    filters,
    statuses,
    sorts,
    paging,
    inquiries,
}: Props) {
    const [search, setSearch] = useState(filters.q);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const filter = (changes: Partial<Filters>) => {
        const next = { ...filters, q: search, ...changes };

        router.get(
            inquiriesPage({
                query: {
                    ...(next.q ? { q: next.q } : {}),
                    ...(next.status ? { status: next.status } : {}),
                    ...(next.sort !== sorts[0]?.value
                        ? { sort: next.sort }
                        : {}),
                },
            }).url,
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const find = (q: string) => {
        setSearch(q);
        clearTimeout(timer.current);
        timer.current = setTimeout(() => filter({ q }), 300);
    };

    const record = (
        <>
            <FilePlus aria-hidden={true} className="size-4" />
            Record an inquiry
        </>
    );

    const filtered = Boolean(filters.q || filters.status);

    return (
        <>
            <Head title="Inquiries" />
            <PageHead
                title="Inquiries"
                action={
                    <Link href={create()} className={staffButton()}>
                        {record}
                    </Link>
                }
            >
                <span className="lg:hidden">From the leads you own.</span>
                <span className="hidden lg:inline">
                    Inquiries from the leads you own, from first request to
                    completion.
                </span>
            </PageHead>

            {unclaimed.length > 0 && (
                <ul className="flex flex-col gap-3 lg:mb-6">
                    {unclaimed.map((lead) => (
                        <li
                            key={lead.id}
                            className="flex flex-col gap-3 rounded-md border border-amber-200 bg-amber-50 p-4 text-amber-800 lg:flex-row lg:items-center lg:gap-3 lg:py-3.5"
                        >
                            <Bell
                                aria-hidden={true}
                                className="hidden size-5 shrink-0 lg:block"
                            />
                            <p className="flex-1">
                                <Link
                                    href={show(lead.reference)}
                                    className="font-bold hover:underline"
                                >
                                    {lead.name} sent an inquiry {lead.since}.
                                </Link>{' '}
                                {lead.detail} Nobody has claimed it.
                            </p>
                            <ClaimButton
                                leadId={lead.id}
                                name={lead.name}
                                size="tap"
                                className="max-lg:min-h-12 max-lg:text-sm"
                            />
                        </li>
                    ))}
                </ul>
            )}

            <InquiryFilters
                search={search}
                onSearch={find}
                status={filters.status}
                onStatus={(status) => filter({ status })}
                statuses={<Options options={statuses} />}
                sort={filters.sort}
                sorts={sorts}
                onSort={(sort) => filter({ sort })}
            />

            <InquiryTable
                rows={inquiries}
                href={(row) => show(row.reference).url}
                actions={(row) => (
                    <>
                        <ViewInquiry
                            reference={row.reference}
                            href={show(row.reference)}
                        />
                        <Menu row={row} />
                    </>
                )}
                phoneAction={(row) => (
                    <div className="pt-1 pr-1">
                        <Menu row={row} />
                    </div>
                )}
                empty={
                    filtered
                        ? 'No inquiry matches. Try another search or filter.'
                        : 'No open inquiries. Claim a lead, or record one for a client.'
                }
            />
            <div className="lg:mt-1 lg:[&>nav]:px-0">
                <Paging paging={paging} list="inquiries" />
            </div>

            <ActionBar>
                <Link href={create()} className={staffButton({ size: 'bar' })}>
                    {record}
                </Link>
            </ActionBar>
        </>
    );
}

function Menu({ row }: { row: Row }) {
    const { reference, client_id, chat_id } = row;
    const [isLosing, setIsLosing] = useState(false);
    const dots = useRef<HTMLButtonElement>(null);

    return (
        <>
            <RowMenu ref={dots} name={reference}>
                {row.can_qualify && (
                    <DropdownMenuItem asChild>
                        <Link href={leads({ query: { inquiry: reference } })}>
                            <Check aria-hidden={true} /> Qualify
                        </Link>
                    </DropdownMenuItem>
                )}
                {row.can_edit && (
                    <DropdownMenuItem asChild>
                        <Link href={edit(reference)}>
                            <Pencil aria-hidden={true} /> Edit details
                        </Link>
                    </DropdownMenuItem>
                )}
                {chat_id !== null && (
                    <DropdownMenuItem asChild>
                        <Link href={inbox({ query: { chat: chat_id } })}>
                            <MessageCircleMore aria-hidden={true} /> Open chat
                        </Link>
                    </DropdownMenuItem>
                )}
                <DropdownMenuItem asChild>
                    <Link href={bookVisit({ query: { client: client_id } })}>
                        <Calendar aria-hidden={true} /> Book a visit
                    </Link>
                </DropdownMenuItem>
                {row.can_qualify && (
                    <DropdownMenuItem
                        onSelect={() => setIsLosing(true)}
                        className={dangerItem}
                    >
                        <X aria-hidden={true} /> Mark as lost
                    </DropdownMenuItem>
                )}
            </RowMenu>
            <MarkLost
                reference={reference}
                open={isLosing}
                onOpenChange={setIsLosing}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    dots.current?.focus();
                }}
            />
        </>
    );
}

Inquiries.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiriesPage() }],
};
