import { Head, Link } from '@inertiajs/react';
import { CircleAlert, Hourglass, Plus, Send, Wallet } from 'lucide-react';
import { useRef, useState } from 'react';
import { Figure } from '@/components/staff/figure';
import { DueButton } from '@/components/staff/money-parts';
import { Paging } from '@/components/staff/paging';
import { PaymentCard } from '@/components/staff/payment-card';
import { RecordPayment } from '@/components/staff/record-payment';
import { Select } from '@/components/staff/select';
import {
    ActionBar,
    Badge,
    EmptyRow,
    Field,
    PageHead,
    Panel,
    StaffButton,
    TabCount,
    tabClass,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { payments as paymentsPage } from '@/routes/accounting';
import { show } from '@/routes/accounting/inquiries';
import type { Option, Paging as PagingData } from '@/types/marketing';
import type { DueRow, PaymentRow, Tile } from '@/types/payments';

type Tab = 'needs' | 'waiting' | 'received';

type Props = {
    tab: Tab;
    tabs: { value: Tab; label: string; count: number }[];
    tiles: Tile[];
    rows: DueRow[];
    received: PaymentRow[];
    paging: PagingData;
    today_received: PaymentRow[];
    /** What a payment can be recorded for. */
    choices: DueRow[];
    /** The inquiry the page was opened for. */
    record: string | null;
    methods: Option[];
    today: string;
};

const icons = [Send, Hourglass, CircleAlert, Wallet];

export default function Payments({
    tab,
    tabs,
    tiles,
    rows,
    received,
    paging,
    today_received,
    choices,
    record,
    methods,
    today,
}: Props) {
    const [reference, setReference] = useState(record);
    const box = useRef<HTMLDivElement>(null);
    // The one picked, or else a check that waits, which only needs its date.
    const chosen =
        choices.find((row) => row.reference === reference) ??
        choices.find((row) => row.due?.check) ??
        choices[0];

    const openForm = (next?: string) => {
        if (next) {
            setReference(next);
        }

        box.current?.scrollIntoView({ behavior: 'smooth' });
        box.current?.focus({ preventScroll: true });
    };
    const action = (row: DueRow, size: 'small' | 'tap') =>
        row.due?.check ? (
            <StaffButton
                variant="outline"
                size={size}
                onClick={() => openForm(row.reference)}
            >
                Confirm
            </StaffButton>
        ) : (
            row.due && (
                <DueButton
                    reference={row.reference}
                    due={row.due}
                    size={size}
                />
            )
        );

    return (
        <>
            <Head title="Payments" />
            <PageHead
                title="Payments"
                action={
                    <StaffButton onClick={() => openForm()}>
                        <Plus aria-hidden={true} className="size-4" />
                        Record payment
                    </StaffButton>
                }
            >
                Request the initial payment and the balance, and confirm what
                clients pay in person.
            </PageHead>

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
                {tiles.map((tile, index) => (
                    <Figure
                        key={tile.label}
                        title={tile.label}
                        icon={icons[index] ?? Wallet}
                        value={tile.value}
                    >
                        {tile.note}
                    </Figure>
                ))}
            </div>

            <nav
                aria-label="Payments"
                className="-mx-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:mt-8 lg:gap-1 lg:border-b lg:border-neutral-200 lg:px-0"
            >
                {tabs.map((row) => (
                    <Link
                        key={row.value}
                        href={paymentsPage({
                            query:
                                row.value === 'needs' ? {} : { tab: row.value },
                        })}
                        preserveState
                        preserveScroll
                        aria-current={row.value === tab ? 'page' : undefined}
                        className={tabClass(row.value === tab)}
                    >
                        {row.label}
                        <TabCount count={row.count} />
                    </Link>
                ))}
            </nav>

            <div id="payments" className="scroll-mt-20">
                {tab === 'received' ? (
                    <ReceivedList payments={received} today={today} />
                ) : (
                    <DueList rows={rows} tab={tab} action={action} />
                )}
                <Paging paging={paging} list="payments" />
            </div>

            <div className="flex flex-col gap-6 lg:mt-8 lg:grid lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start">
                <div
                    ref={box}
                    tabIndex={-1}
                    className="scroll-mt-20 outline-none"
                >
                    <Panel
                        title={
                            chosen
                                ? `Record payment for ${chosen.reference}`
                                : 'Record payment'
                        }
                        bodyClassName="flex flex-col gap-5 p-4 lg:p-5"
                    >
                        {chosen?.due ? (
                            <>
                                <Field id="choice" label="Inquiry">
                                    <Select
                                        id="choice"
                                        value={chosen.reference}
                                        onChange={(event) =>
                                            setReference(event.target.value)
                                        }
                                    >
                                        {choices.map((row) => (
                                            <option
                                                key={row.reference}
                                                value={row.reference}
                                            >
                                                {row.reference}, {row.client},{' '}
                                                {row.due?.for},{' '}
                                                {row.due?.amount}
                                            </option>
                                        ))}
                                    </Select>
                                </Field>
                                <RecordPayment
                                    due={chosen.due}
                                    methods={methods}
                                    today={today}
                                />
                            </>
                        ) : (
                            <p className="text-quiet">
                                No client was asked to pay yet. Send a payment
                                request first, then record what they pay here.
                            </p>
                        )}
                    </Panel>
                </div>
                <section
                    aria-labelledby="received-today"
                    className="flex flex-col gap-3"
                >
                    <h2
                        id="received-today"
                        className="text-lg font-semibold tracking-[-0.02em]"
                    >
                        Received today
                    </h2>
                    {today_received.length === 0 && (
                        <div className="rounded-md border border-neutral-200">
                            <EmptyRow>Nothing yet.</EmptyRow>
                        </div>
                    )}
                    {today_received.map((payment) => (
                        <PaymentCard
                            key={payment.id}
                            payment={payment}
                            today={today}
                            named
                        />
                    ))}
                </section>
            </div>

            <ActionBar>
                <StaffButton size="bar" onClick={() => openForm()}>
                    <Plus aria-hidden={true} className="size-4" />
                    Record payment
                </StaffButton>
            </ActionBar>
        </>
    );
}

/** Who has to pay: a table, or cards on a phone. */
function DueList({
    rows,
    tab,
    action,
}: {
    rows: DueRow[];
    tab: Tab;
    action: (row: DueRow, size: 'small' | 'tap') => React.ReactNode;
}) {
    if (rows.length === 0) {
        return (
            <div className="rounded-md border border-neutral-200 lg:mt-4">
                <EmptyRow>
                    {tab === 'needs'
                        ? 'Nothing needs you now. An inquiry shows here once its client approves the quotation.'
                        : 'No client has a payment to make.'}
                </EmptyRow>
            </div>
        );
    }

    const status = (row: DueRow) => (
        <>
            {row.due?.is_late ? (
                <Badge label="Overdue" tone="rose" />
            ) : (
                row.status && <Badge {...row.status} />
            )}
            <span className="mt-1 block text-[13px] text-quiet">
                {row.due?.note}
            </span>
        </>
    );

    return (
        <>
            <table className="mt-3 hidden w-full table-fixed border-collapse lg:table">
                <thead>
                    <tr className="border-b border-neutral-200">
                        <th scope="col" className={cn(thClass, 'w-[26%]')}>
                            Inquiry
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[13%]')}>
                            For
                        </th>
                        <th
                            scope="col"
                            className={cn(thClass, 'w-[14%] text-right')}
                        >
                            Amount
                        </th>
                        <th
                            scope="col"
                            className={cn(thClass, 'w-[14%] text-right')}
                        >
                            Inquiry total
                        </th>
                        <th scope="col" className={thClass}>
                            Status
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[16%]')}>
                            <span className="sr-only">What you can do</span>
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-neutral-200 border-b border-neutral-200">
                    {rows.map((row) => (
                        <tr key={row.reference}>
                            <td className="p-3">
                                <Link
                                    href={show(row.reference)}
                                    className="block truncate font-semibold hover:underline"
                                >
                                    {row.reference}, {row.client}
                                </Link>
                                <p className="truncate text-[13px] text-quiet">
                                    {row.title}
                                </p>
                            </td>
                            <td className="p-3">{row.due?.for}</td>
                            <td className="p-3 text-right font-semibold">
                                {row.due?.amount}
                            </td>
                            <td className="p-3 text-right">{row.total}</td>
                            <td className="p-3">{status(row)}</td>
                            <td className="p-3 text-right">
                                {action(row, 'small')}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <ul className="divide-y divide-neutral-200 rounded-md border border-neutral-200 lg:hidden">
                {rows.map((row) => (
                    <li key={row.reference} className="p-4">
                        <div className="flex items-start justify-between gap-3">
                            <Link
                                href={show(row.reference)}
                                className="min-w-0"
                            >
                                <span className="block font-semibold">
                                    {row.reference}, {row.client}
                                </span>
                                <span className="block text-[13px] text-quiet">
                                    {row.due?.for} of {row.total}
                                </span>
                            </Link>
                            <strong className="shrink-0 font-semibold">
                                {row.due?.amount}
                            </strong>
                        </div>
                        <div className="mt-3 flex items-center justify-between gap-3">
                            <div>{status(row)}</div>
                            {action(row, 'tap')}
                        </div>
                    </li>
                ))}
            </ul>
        </>
    );
}

function ReceivedList({
    payments,
    today,
}: {
    payments: PaymentRow[];
    today: string;
}) {
    return payments.length === 0 ? (
        <div className="rounded-md border border-neutral-200 lg:mt-4">
            <EmptyRow>No payments received yet.</EmptyRow>
        </div>
    ) : (
        <div className="grid gap-4 lg:mt-4 lg:grid-cols-2 lg:items-start">
            {payments.map((payment) => (
                <PaymentCard
                    key={payment.id}
                    payment={payment}
                    today={today}
                    named
                />
            ))}
        </div>
    );
}

Payments.layout = {
    breadcrumbs: [{ title: 'Payments', href: paymentsPage() }],
};
