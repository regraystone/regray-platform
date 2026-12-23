import { Head, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { InquiryMenu, ViewInquiry } from '@/components/staff/inquiry-menu';
import {
    InquiryFilters,
    InquiryTable,
    Options,
} from '@/components/staff/inquiry-table';
import { Paging } from '@/components/staff/paging';
import { PageHead } from '@/components/staff/ui';
import { inquiries as inquiriesPage } from '@/routes/sales';
import { show } from '@/routes/sales/inquiries';
import type { Option, Paging as PagingData } from '@/types/marketing';
import type { InquiryListRow } from '@/types/sales';

type Filters = { q: string; status: string | null; sort: string };

type Props = {
    filters: Filters;
    statuses: Option[];
    payments: Option[];
    sorts: Option[];
    paging: PagingData;
    inquiries: InquiryListRow[];
};

export default function Inquiries({
    filters,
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

    return (
        <>
            <Head title="Inquiries" />
            <PageHead title="Inquiries">
                <span className="lg:hidden">
                    Every inquiry assigned to you.
                </span>
                <span className="max-lg:hidden">
                    Every inquiry assigned to you and where it stands.
                </span>
            </PageHead>

            <InquiryFilters
                search={search}
                onSearch={find}
                status={filters.status}
                onStatus={(status) => filter({ status })}
                statuses={
                    <>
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
                        <InquiryMenu row={row} />
                    </>
                )}
                phoneAction={(row) => (
                    <div className="pt-1 pr-1">
                        <InquiryMenu row={row} />
                    </div>
                )}
                empty={
                    filters.q || filters.status
                        ? 'No inquiry matches. Try another search or status.'
                        : 'No open inquiries. Marketing assigns them to you.'
                }
            />
            <div className="lg:mt-1 [&>nav]:px-0">
                <Paging paging={paging} list="inquiries" />
            </div>
        </>
    );
}

Inquiries.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiriesPage() }],
};
