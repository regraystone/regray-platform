import { Head, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { ViewInquiry } from '@/components/staff/inquiry-menu';
import {
    InquiryFilters,
    InquiryTable,
    Options,
} from '@/components/staff/inquiry-table';
import { Paging } from '@/components/staff/paging';
import { PaymentMenu } from '@/components/staff/payment-menu';
import { PageHead } from '@/components/staff/ui';
import { inquiries as inquiriesPage } from '@/routes/accounting';
import { show } from '@/routes/accounting/inquiries';
import type {
    Option,
    Paging as PagingData,
    StatusBadge,
} from '@/types/marketing';
import type { Due } from '@/types/payments';
import type { ListedInquiry } from '@/types/sales';

type Row = ListedInquiry & {
    payment: { status: StatusBadge | null; due: Due | null };
    /** Once this user joined the group chat. */
    chat_id: number | null;
};

type Filters = { q: string; status: string | null; sort: string };

type Props = {
    filters: Filters;
    statuses: Option[];
    payments: Option[];
    sorts: Option[];
    paging: PagingData;
    inquiries: Row[];
    methods: Option[];
    today: string;
};

export default function Inquiries({
    filters,
    statuses,
    payments,
    sorts,
    paging,
    inquiries,
    methods,
    today,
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

    const menu = ({ reference, client, payment, chat_id }: Row) => (
        <PaymentMenu
            reference={reference}
            client={client}
            status={payment.status}
            due={payment.due}
            methods={methods}
            today={today}
            chatId={chat_id}
        />
    );

    return (
        <>
            <Head title="Inquiries" />
            <PageHead title="Inquiries">
                An inquiry appears here once the client approves the quotation.
                You can read everything and change only payments.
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
                        {menu(row)}
                    </>
                )}
                phoneAction={(row) => (
                    <div className="pt-1 pr-1">{menu(row)}</div>
                )}
                empty={
                    filters.q || filters.status
                        ? 'No inquiry matches. Try another search or status.'
                        : 'No open inquiries. They show once the client approves a quotation.'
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
