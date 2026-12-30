import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeftRight, MessageCircleMore, Stamp } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ChangeTeam } from '@/components/admin/reassign';
import { ViewInquiry } from '@/components/staff/inquiry-menu';
import {
    InquiryFilters,
    InquiryTable,
    Options,
} from '@/components/staff/inquiry-table';
import { Paging } from '@/components/staff/paging';
import { NoMenu, RowMenu } from '@/components/staff/row-actions';
import { PageHead } from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useWindows } from '@/hooks/use-windows';
import { inquiries as inquiriesPage } from '@/routes/owner';
import { show } from '@/routes/owner/inquiries';
import { inbox } from '@/routes/staff';
import type {
    Option,
    Paging as PagingData,
    StaffOption,
} from '@/types/marketing';
import type { OwnerInquiryRow } from '@/types/owner';

type Filters = { q: string; status: string | null; sort: string };

type Props = {
    filters: Filters;
    statuses: Option[];
    sorts: Option[];
    paging: PagingData;
    inquiries: OwnerInquiryRow[];
    /** Who can take over an inquiry. Null for who may not change its team. */
    people: { sales: StaffOption[]; draftsmen: StaffOption[] } | null;
};

export default function Inquiries({
    filters,
    statuses,
    sorts,
    paging,
    inquiries,
    people,
}: Props) {
    const [search, setSearch] = useState(filters.q);
    const windows = useWindows<OwnerInquiryRow>();
    const changing = windows.opened;
    const change = people ? windows.open : undefined;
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

    return (
        <>
            <Head title="Inquiries" />
            <PageHead title="Inquiries">
                Every inquiry at Regray. The ones that need you come first.
            </PageHead>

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
                        <Menu row={row} onChange={change} />
                    </>
                )}
                phoneAction={(row) => (
                    <div className="pt-1 pr-1">
                        <Menu row={row} onChange={change} />
                    </div>
                )}
                empty="No inquiry matches. Try another search or filter."
            />
            <div className="lg:mt-1 lg:[&>nav]:px-0">
                <Paging paging={paging} list="inquiries" />
            </div>
            {people && changing?.team && (
                <ChangeTeam
                    row={changing}
                    team={changing.team}
                    people={people}
                    onClose={() => windows.close(false)}
                />
            )}
        </>
    );
}

/** Review what waits for the Owner, read the group chat, and for the Administrator, change the team. */
function Menu({
    row,
    onChange,
}: {
    row: OwnerInquiryRow;
    onChange?: (row: OwnerInquiryRow) => void;
}) {
    const { reference, review, chat_id } = row;
    const change = row.team && onChange;

    return review || chat_id !== null || change ? (
        <RowMenu name={reference}>
            {review && (
                <DropdownMenuItem asChild>
                    <Link href={review.url}>
                        <Stamp aria-hidden={true} /> {review.button}
                    </Link>
                </DropdownMenuItem>
            )}
            {chat_id !== null && (
                <DropdownMenuItem asChild>
                    <Link href={inbox({ query: { chat: chat_id } })}>
                        <MessageCircleMore aria-hidden={true} /> Read chat
                    </Link>
                </DropdownMenuItem>
            )}
            {change && (
                <DropdownMenuItem onSelect={() => change(row)}>
                    <ArrowLeftRight aria-hidden={true} /> Change team
                </DropdownMenuItem>
            )}
        </RowMenu>
    ) : (
        <NoMenu />
    );
}

Inquiries.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiriesPage() }],
};
