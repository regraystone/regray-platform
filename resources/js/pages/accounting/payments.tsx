import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { ViewWindow } from '@/components/admin/view-window';
import { ViewInquiry } from '@/components/staff/inquiry-menu';
import { InquiryFilters, Options } from '@/components/staff/inquiry-table';
import { Paging } from '@/components/staff/paging';
import { PaymentMenu } from '@/components/staff/payment-menu';
import { ViewButton } from '@/components/staff/row-actions';
import {
    Badge,
    EmptyRow,
    PageHead,
    staffButton,
    thClass,
} from '@/components/staff/ui';
import { useIsAdministrator } from '@/hooks/use-mine';
import { cn } from '@/lib/utils';
import { payments as paymentsPage } from '@/routes/accounting';
import { show } from '@/routes/accounting/inquiries';
import { show as ownerShow } from '@/routes/owner/inquiries';
import type { Option, Paging as PagingData } from '@/types/marketing';
import type { DueRow } from '@/types/payments';

type Filters = { q: string; status: string; sort: string };

type Props = {
    filters: Filters;
    statuses: Option[];
    sorts: Option[];
    rows: DueRow[];
    paging: PagingData;
    methods: Option[];
    today: string;
};

/** Every inquiry whose client approved a quotation: bill each step, and record what is paid in person. */
export default function Payments({
    filters,
    statuses,
    sorts,
    rows,
    paging,
    methods,
    today,
}: Props) {
    const [search, setSearch] = useState(filters.q);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const filter = (changes: Partial<Filters>) => {
        const next = { ...filters, q: search, ...changes };

        router.get(
            paymentsPage({
                query: {
                    ...(next.q ? { q: next.q } : {}),
                    ...(next.status !== statuses[0]?.value
                        ? { status: next.status }
                        : {}),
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
            <Head title="Payments" />
            <PageHead title="Payments">
                Bill each step of the payment schedule, and record what clients
                pay in person.
            </PageHead>

            <InquiryFilters
                label="Search payments"
                allLabel={null}
                search={search}
                onSearch={find}
                status={filters.status}
                onStatus={(status) =>
                    filter({ status: status ?? statuses[0]?.value })
                }
                statuses={<Options options={statuses} />}
                sort={filters.sort}
                sorts={sorts}
                onSort={(sort) => filter({ sort })}
            />

            <div
                id="payments"
                className="overflow-hidden rounded-md border border-neutral-200"
            >
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[900px] border-collapse text-sm">
                        <thead>
                            <tr className="border-b border-neutral-200 bg-neutral-50">
                                <th scope="col" className={thClass}>
                                    Inquiry
                                </th>
                                <th scope="col" className={thClass}>
                                    Step
                                </th>
                                <th
                                    scope="col"
                                    className={cn(thClass, 'text-right')}
                                >
                                    Paid amount
                                </th>
                                <th
                                    scope="col"
                                    className={cn(thClass, 'text-right')}
                                >
                                    Balance
                                </th>
                                <th scope="col" className={thClass}>
                                    Status
                                </th>
                                <th
                                    scope="col"
                                    className={cn(thClass, 'text-right')}
                                >
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row) => (
                                <PaymentRow
                                    key={row.reference}
                                    row={row}
                                    methods={methods}
                                    today={today}
                                />
                            ))}
                        </tbody>
                    </table>
                </div>
                {rows.length === 0 && (
                    <EmptyRow>
                        {filters.q
                            ? 'No payment matches. Try another search or status.'
                            : 'Nothing here. Inquiries show once the client approves a quotation.'}
                    </EmptyRow>
                )}
                <Paging paging={paging} list="payments" />
            </div>
        </>
    );
}

function PaymentRow({
    row,
    methods,
    today,
}: {
    row: DueRow;
    methods: Option[];
    today: string;
}) {
    const { due } = row;
    const isAdministrator = useIsAdministrator();
    // The Administrator has one inquiry page, under Clients.
    const page = (isAdministrator ? ownerShow : show)(row.reference, {
        query: { tab: 'payments' },
    });
    const [isOpen, setIsOpen] = useState(false);
    const cell = 'p-3 align-middle';

    return (
        <tr className="border-b border-neutral-200 last:border-b-0">
            <td className={cell}>
                <Link
                    href={page}
                    className="block font-semibold hover:underline"
                >
                    {row.reference}, {row.client}
                </Link>
            </td>
            <td className={cell}>
                {due ? (
                    <>
                        {due.step.position} of {due.step.count}, {due.step.name}
                    </>
                ) : (
                    <span className="text-quiet">Nothing left to bill</span>
                )}
            </td>
            <td className={cn(cell, 'text-right font-semibold')}>{row.paid}</td>
            <td className={cn(cell, 'text-right')}>{row.balance}</td>
            <td className={cell}>
                {row.status ? (
                    <Badge {...row.status} />
                ) : (
                    <span className="text-quiet">Not billed yet</span>
                )}
            </td>
            <td className={cell}>
                <div className="flex justify-end">
                    {isAdministrator ? (
                        <ViewButton
                            name={row.reference}
                            onClick={() => setIsOpen(true)}
                        />
                    ) : (
                        <ViewInquiry reference={row.reference} href={page} />
                    )}
                    <PaymentMenu
                        reference={row.reference}
                        client={row.client}
                        status={row.status}
                        due={due}
                        methods={methods}
                        today={today}
                    />
                </div>
                {isOpen && (
                    <ViewWindow
                        title={row.reference}
                        description={row.client}
                        onClose={() => setIsOpen(false)}
                        action={
                            <Link
                                href={page}
                                className={staffButton({ variant: 'outline' })}
                            >
                                Open inquiry
                            </Link>
                        }
                        rows={[
                            [
                                'Status',
                                row.status ? (
                                    <Badge key="status" {...row.status} />
                                ) : (
                                    'Not billed yet'
                                ),
                            ],
                            [
                                'Step to bill',
                                due
                                    ? `${due.step.position} of ${due.step.count}, ${due.step.name}`
                                    : 'Nothing left to bill',
                            ],
                            ['Paid', row.paid],
                            ['Balance', row.balance],
                            ['Total', row.total],
                        ]}
                    />
                )}
            </td>
        </tr>
    );
}

Payments.layout = {
    breadcrumbs: [{ title: 'Payments', href: paymentsPage() }],
};
