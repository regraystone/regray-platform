import { Head, Link, router } from '@inertiajs/react';
import { ClipboardCheck } from 'lucide-react';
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
import { inquiries as inquiriesPage } from '@/routes/records';
import { show as checkPage } from '@/routes/records/checks';
import { show } from '@/routes/records/inquiries';
import type { Option, Paging as PagingData } from '@/types/marketing';
import type { ListedInquiry } from '@/types/sales';

type Row = ListedInquiry & {
    /** Paid, and not checked yet. */
    waiting: boolean;
};

type Filters = { q: string; status: string | null; sort: string };

type Props = {
    filters: Filters;
    checks: Option[];
    statuses: Option[];
    payments: Option[];
    sorts: Option[];
    paging: PagingData;
    inquiries: Row[];
};

export default function Inquiries({
    filters,
    checks,
    statuses,
    payments,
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

    const menu = ({ reference, waiting }: Row) =>
        waiting ? (
            <RowMenu name={reference}>
                <DropdownMenuItem asChild>
                    <Link href={checkPage(reference)}>
                        <ClipboardCheck aria-hidden={true} /> Check order
                    </Link>
                </DropdownMenuItem>
            </RowMenu>
        ) : (
            <NoMenu />
        );

    return (
        <>
            <Head title="Inquiries" />
            <PageHead title="Inquiries">
                An inquiry appears here once its initial payment is in. You can
                read everything and change nothing.
            </PageHead>

            <InquiryFilters
                search={search}
                onSearch={find}
                status={filters.status}
                onStatus={(status) => filter({ status })}
                statuses={
                    <>
                        <optgroup label="Order check">
                            <Options options={checks} />
                        </optgroup>
                        <optgroup label="Inquiry status">
                            <Options options={statuses} />
                        </optgroup>
                        <optgroup label="Payment status">
                            <Options options={payments} />
                        </optgroup>
                    </>
                }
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
                        {menu(row)}
                    </>
                )}
                phoneAction={(row) => (
                    <div className="pt-1 pr-1">{menu(row)}</div>
                )}
                empty={
                    filters.q || filters.status
                        ? 'No inquiry matches. Try another search or status.'
                        : 'No open inquiries. They show once their initial payment is in.'
                }
            />
            <div className="lg:mt-1 lg:[&>nav]:px-0">
                <Paging paging={paging} list="inquiries" />
            </div>
        </>
    );
}

Inquiries.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiriesPage() }],
};
