import { Head, Link, router } from '@inertiajs/react';
import { FileText, HardHat, MessageCircleMore } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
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
import { inquiries as inquiriesPage } from '@/routes/installation';
import { show } from '@/routes/installation/inquiries';
import { inbox } from '@/routes/staff';
import type { Option, Paging as PagingData } from '@/types/marketing';
import type { ListedInquiry } from '@/types/sales';

type Row = ListedInquiry & {
    /** What they can do with its installer. */
    action: { label: string; url: string } | null;
    job_order_url: string | null;
    /** The group chat, once they are in it. */
    chat_id: number | null;
};

type Filters = { q: string; status: string | null; sort: string };

type Props = {
    filters: Filters;
    statuses: Option[];
    sorts: Option[];
    paging: PagingData;
    inquiries: Row[];
};

export default function Inquiries({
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

    return (
        <>
            <Head title="Inquiries" />
            <PageHead title="Inquiries">
                An inquiry appears here once its job order says it needs an
                installer.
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
                        <Menu row={row} />
                    </>
                )}
                phoneAction={(row) => (
                    <div className="pt-1 pr-1">
                        <Menu row={row} />
                    </div>
                )}
                empty="No inquiry matches. Try another search or filter."
            />
            <div className="lg:mt-1 lg:[&>nav]:px-0">
                <Paging paging={paging} list="inquiries" />
            </div>
        </>
    );
}

function Menu({ row }: { row: Row }) {
    const { reference, action, job_order_url, chat_id } = row;

    if (!action && !job_order_url && chat_id === null) {
        return <NoMenu />;
    }

    return (
        <RowMenu name={reference}>
            {action && (
                <DropdownMenuItem asChild>
                    <Link href={action.url}>
                        <HardHat aria-hidden={true} /> {action.label}
                    </Link>
                </DropdownMenuItem>
            )}
            {job_order_url && (
                <DropdownMenuItem asChild>
                    <a href={job_order_url} target="_blank" rel="noreferrer">
                        <FileText aria-hidden={true} /> Open job order
                    </a>
                </DropdownMenuItem>
            )}
            {chat_id !== null && (
                <DropdownMenuItem asChild>
                    <Link href={inbox({ query: { chat: chat_id } })}>
                        <MessageCircleMore aria-hidden={true} /> Open chat
                    </Link>
                </DropdownMenuItem>
            )}
        </RowMenu>
    );
}

Inquiries.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiriesPage() }],
};
