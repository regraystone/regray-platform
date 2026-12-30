import { Head } from '@inertiajs/react';
import { InquiryMenu, ViewInquiry } from '@/components/staff/inquiry-menu';
import {
    InquiryFilters,
    InquiryTable,
    Options,
} from '@/components/staff/inquiry-table';
import { Paging } from '@/components/staff/paging';
import { PageHead } from '@/components/staff/ui';
import { useFilters } from '@/hooks/use-filters';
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
    const { search, find, filter } = useFilters(
        filters,
        (next) =>
            inquiriesPage({
                query: {
                    ...(next.q ? { q: next.q } : {}),
                    ...(next.status ? { status: next.status } : {}),
                    ...(next.sort !== sorts[0]?.value
                        ? { sort: next.sort }
                        : {}),
                },
            }).url,
    );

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
