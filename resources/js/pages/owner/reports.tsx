import { Head, Link, router } from '@inertiajs/react';
import {
    Calendar,
    CircleAlert,
    CircleCheck,
    Clock,
    FileText,
    Hourglass,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import { Figure } from '@/components/staff/figure';
import {
    dialogClass,
    dialogTitleClass,
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    Panel,
    StaffButton,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { reports } from '@/routes/owner';

type Bar = { label: string; count: number };

type Props = {
    from: string;
    to: string;
    today: string;
    range: string;
    quoted: { short: string; full: string; count: number };
    approved: { short: string; full: string; percent: number | null };
    /** "5 hours", or null when nothing was decided. */
    approval_time: string | null;
    leads: { total: number; sources: Bar[]; outcomes: Bar[]; reasons: Bar[] };
    collected: {
        short: string;
        full: string;
        count: number;
        refunded: string | null;
        methods: { label: string; amount: string; percent: number }[];
    };
    /** What clients owe now, whatever the dates. */
    outstanding: { short: string; full: string; count: number };
    /** The stock today, whatever the dates. */
    stock: {
        slabs: number;
        stones: number;
        held: number;
        furniture: number;
        supplies: number;
        low: { name: string; left: string; level: number }[];
    };
    preorders: {
        waiting: number;
        late: number;
        next: string | null;
        rows: {
            id: number;
            name: string;
            reference: string;
            client: string;
            expected: string | null;
            late: string;
            url: string;
        }[];
    };
    projects: {
        finished: number;
        on_time: number;
        late: number;
        /** The share finished on time, or null when none finished. */
        percent: number | null;
        completed: number;
        delayed: number;
        /** Delayed today, whatever the dates. */
        rows: {
            reference: string;
            client: string;
            title: string;
            since: string;
            days: string;
            reason: string;
            url: string;
        }[];
    };
    overdue: {
        total: string;
        rows: {
            reference: string;
            client: string;
            sales: string | null;
            late: string;
            amount: string;
            url: string;
        }[];
    };
};

export default function Reports({
    from,
    to,
    today,
    range,
    quoted,
    approved,
    approval_time,
    leads,
    collected,
    outstanding,
    stock,
    preorders,
    projects,
    overdue,
}: Props) {
    const lost = leads.reasons.reduce((sum, reason) => sum + reason.count, 0);
    const dates = (className?: string) => (
        <RangeDialog
            key={`${from} ${to}`}
            from={from}
            to={to}
            today={today}
            range={range}
            className={className}
        />
    );

    return (
        <>
            <Head title="Reports" />
            <PageHead title="Reports" action={dates()}>
                Leads, quotations, payments, approval time, stock, preorders and
                projects.
            </PageHead>
            <div className="lg:hidden">{dates('w-full')}</div>

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-3 lg:gap-4">
                <Figure
                    title="Quoted"
                    icon={FileText}
                    value={quoted.short}
                    full={quoted.full}
                >
                    {quoted.count}{' '}
                    {quoted.count === 1 ? 'quotation' : 'quotations'}
                </Figure>
                <Figure
                    title="Approved by clients"
                    icon={CircleCheck}
                    value={approved.short}
                    full={approved.full}
                >
                    {approved.percent === null
                        ? 'Nothing quoted yet'
                        : `${approved.percent}% of the quoted value`}
                </Figure>
                <Figure
                    title="Owner approval time"
                    icon={Clock}
                    value={approval_time ?? 'None yet'}
                >
                    {approval_time
                        ? 'Average per quotation'
                        : 'No quotation was decided on these dates'}
                </Figure>
                <Figure
                    title="Collected"
                    icon={Wallet}
                    value={collected.short}
                    full={collected.full}
                >
                    {collected.count}{' '}
                    {collected.count === 1 ? 'payment' : 'payments'}
                    {collected.refunded && `, ${collected.refunded} refunded`}
                </Figure>
                <Figure
                    title="Outstanding now"
                    icon={Hourglass}
                    value={outstanding.short}
                    full={outstanding.full}
                >
                    {outstanding.count}{' '}
                    {outstanding.count === 1 ? 'inquiry' : 'inquiries'} not
                    fully paid
                </Figure>
                <Figure
                    title="Overdue now"
                    icon={CircleAlert}
                    value={overdue.total}
                >
                    {overdue.rows.length}{' '}
                    {overdue.rows.length === 1 ? 'balance' : 'balances'}
                </Figure>
            </div>

            <div className="grid gap-6 lg:mt-6 lg:grid-cols-2 lg:items-start">
                <Panel title="Collected by" aside={collected.full}>
                    {collected.methods.length === 0 ? (
                        <EmptyRow>No payments on these dates.</EmptyRow>
                    ) : (
                        <ul className="flex flex-col gap-4 p-4 lg:p-5">
                            {collected.methods.map((method) => (
                                <li key={method.label}>
                                    <p className="flex justify-between gap-3 text-sm">
                                        <span>{method.label}</span>
                                        <span className="font-semibold">
                                            {method.amount}
                                        </span>
                                    </p>
                                    <span
                                        aria-hidden={true}
                                        className="mt-1.5 block h-2.5 min-w-1 rounded-r bg-neutral-900"
                                        style={{ width: `${method.percent}%` }}
                                    />
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
                <Panel title="Overdue balances" aside="Now, whatever the dates">
                    {overdue.rows.length === 0 ? (
                        <EmptyRow>No balance is late.</EmptyRow>
                    ) : (
                        <ul className="divide-y divide-neutral-200">
                            {overdue.rows.map((row) => (
                                <li key={row.reference}>
                                    <Link
                                        href={row.url}
                                        className="flex items-start justify-between gap-3 px-4 py-3 hover:bg-neutral-50 lg:px-5"
                                    >
                                        <span className="min-w-0">
                                            <span className="block font-semibold">
                                                {row.reference}, {row.client}
                                            </span>
                                            <span className="block text-[13px] text-quiet">
                                                {row.late} late
                                                {row.sales && `, ${row.sales}`}
                                            </span>
                                        </span>
                                        <span className="shrink-0 font-semibold">
                                            {row.amount}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>

            <div className="grid gap-6 lg:mt-6 lg:grid-cols-2 lg:items-start">
                <Panel title="Stock on hand" aside="Now, whatever the dates">
                    <dl className="divide-y divide-dashed divide-neutral-200 px-4 lg:px-5">
                        <Row
                            label="Slabs for sale"
                            value={`${stock.slabs}`}
                            note={`${stock.stones} ${stock.stones === 1 ? 'stone' : 'stones'}`}
                        />
                        <Row
                            label="Slabs held for paid orders"
                            value={`${stock.held}`}
                        />
                        <Row
                            label="Returned furniture for sale"
                            value={
                                stock.furniture === 0
                                    ? 'None'
                                    : `${stock.furniture}`
                            }
                        />
                        <Row
                            label="Supplies kept"
                            value={`${stock.supplies}`}
                            note={
                                stock.low.length === 0
                                    ? 'None low'
                                    : `${stock.low.length} low`
                            }
                        />
                    </dl>
                    {stock.low.length > 0 && (
                        <div className="mx-4 border-t border-neutral-200 pt-4 pb-3 lg:mx-5">
                            <h3 className="text-sm font-semibold">
                                At or below the low-stock level
                            </h3>
                            <dl className="divide-y divide-dashed divide-neutral-200">
                                {stock.low.map((item) => (
                                    <div
                                        key={item.name}
                                        className="flex justify-between gap-4 py-2.5"
                                    >
                                        <dt className="min-w-0 text-[13px] break-words text-quiet">
                                            {item.name}
                                        </dt>
                                        <dd className="shrink-0 text-[13px] font-semibold text-amber-800">
                                            {item.left} left, level {item.level}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </div>
                    )}
                </Panel>
                <Panel
                    title="Preorders"
                    aside={`${preorders.waiting} waiting, ${preorders.late} late`}
                >
                    {preorders.waiting === 0 ? (
                        <EmptyRow>
                            No client is waiting for a preorder.
                        </EmptyRow>
                    ) : preorders.rows.length === 0 ? (
                        <EmptyRow>
                            None is late.
                            {preorders.next &&
                                ` The next one is expected ${preorders.next}.`}
                        </EmptyRow>
                    ) : (
                        <ul className="divide-y divide-neutral-200">
                            {preorders.rows.map((row) => (
                                <li key={row.id}>
                                    <Link
                                        href={row.url}
                                        className="flex items-start justify-between gap-3 px-4 py-3 hover:bg-neutral-50 lg:px-5"
                                    >
                                        <span className="min-w-0">
                                            <span className="block font-semibold">
                                                {row.name}
                                            </span>
                                            <span className="block text-[13px] text-quiet">
                                                {row.reference}, {row.client}.
                                                Expected {row.expected}
                                            </span>
                                        </span>
                                        <span className="shrink-0 font-semibold text-rose-700">
                                            {row.late} late
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>

            <div className="grid gap-6 lg:mt-6 lg:grid-cols-2 lg:items-start">
                <Panel title="Projects" aside={`${projects.finished} finished`}>
                    <dl className="divide-y divide-dashed divide-neutral-200 px-4 lg:px-5">
                        <Row
                            label="Finished on time"
                            value={`${projects.on_time}`}
                            note={
                                projects.percent === null
                                    ? 'None finished on these dates'
                                    : `${projects.percent}% of those finished`
                            }
                        />
                        <Row
                            label="Finished after the target date"
                            value={`${projects.late}`}
                        />
                        <Row
                            label="Inquiries completed"
                            value={`${projects.completed}`}
                        />
                        <Row
                            label="Inquiries marked Delayed"
                            value={`${projects.delayed}`}
                        />
                    </dl>
                </Panel>
                <Panel title="Delayed now" aside="Now, whatever the dates">
                    {projects.rows.length === 0 ? (
                        <EmptyRow>No inquiry is delayed.</EmptyRow>
                    ) : (
                        <ul className="divide-y divide-neutral-200">
                            {projects.rows.map((row) => (
                                <li key={row.reference}>
                                    <Link
                                        href={row.url}
                                        className="flex items-start justify-between gap-3 px-4 py-3 hover:bg-neutral-50 lg:px-5"
                                    >
                                        <span className="min-w-0">
                                            <span className="block font-semibold">
                                                {row.reference}, {row.client}
                                            </span>
                                            <span className="block text-[13px] break-words text-quiet">
                                                {row.title}.{' '}
                                                {row.reason ||
                                                    'No reason given.'}
                                            </span>
                                        </span>
                                        <span className="shrink-0 text-right text-[13px]">
                                            <span className="block font-semibold text-rose-700">
                                                {row.days}
                                            </span>
                                            <span className="block text-quiet">
                                                Since {row.since}
                                            </span>
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>

            <div className="grid gap-6 lg:mt-6 lg:grid-cols-2 lg:items-start">
                <Panel
                    title="Leads by source"
                    aside={`${leads.total} ${leads.total === 1 ? 'lead' : 'leads'}`}
                >
                    {leads.total === 0 ? (
                        <EmptyRow>No leads on these dates.</EmptyRow>
                    ) : (
                        <Bars bars={leads.sources} />
                    )}
                </Panel>
                <Panel title="What happened to the leads">
                    {leads.total === 0 ? (
                        <EmptyRow>No leads on these dates.</EmptyRow>
                    ) : (
                        <>
                            <Bars bars={leads.outcomes} />
                            {lost > 0 && (
                                <div className="mx-4 border-t border-neutral-200 pt-4 pb-3 lg:mx-5">
                                    <h3 className="text-sm font-semibold">
                                        Why {lost} {lost === 1 ? 'was' : 'were'}{' '}
                                        lost
                                    </h3>
                                    <dl className="divide-y divide-dashed divide-neutral-200">
                                        {leads.reasons.map((reason) => (
                                            <div
                                                key={reason.label}
                                                className="flex justify-between gap-4 py-2.5"
                                            >
                                                <dt className="min-w-0 text-[13px] break-words text-quiet">
                                                    {reason.label}
                                                </dt>
                                                <dd className="font-semibold">
                                                    {reason.count}
                                                </dd>
                                            </div>
                                        ))}
                                    </dl>
                                </div>
                            )}
                        </>
                    )}
                </Panel>
            </div>
        </>
    );
}

function Row({
    label,
    value,
    note,
}: {
    label: string;
    value: string;
    note?: string;
}) {
    return (
        <div className="flex items-baseline justify-between gap-4 py-3">
            <dt className="min-w-0 text-sm">
                {label}
                {note && (
                    <span className="block text-[13px] text-quiet">{note}</span>
                )}
            </dt>
            <dd className="shrink-0 text-right font-semibold">{value}</dd>
        </div>
    );
}

/** Each bar is as long as its share of the longest one. */
function Bars({ bars }: { bars: Bar[] }) {
    const most = Math.max(1, ...bars.map((bar) => bar.count));

    return (
        <ul className="flex flex-col gap-3 p-4 lg:p-5">
            {bars.map((bar) => (
                <li
                    key={bar.label}
                    className="grid grid-cols-[122px_1fr_32px] items-center lg:grid-cols-[144px_1fr_48px]"
                >
                    <span className="pr-2 text-sm">{bar.label}</span>
                    <span
                        aria-hidden={true}
                        className="h-[18px] rounded-r bg-neutral-900"
                        style={{ width: `${(bar.count / most) * 100}%` }}
                    />
                    <span className="text-right text-sm font-semibold">
                        {bar.count}
                    </span>
                </li>
            ))}
        </ul>
    );
}

function RangeDialog({
    from,
    to,
    today,
    range,
    className,
}: {
    from: string;
    to: string;
    today: string;
    range: string;
    className?: string;
}) {
    const [open, setOpen] = useState(false);
    const [first, setFirst] = useState(from);
    const [last, setLast] = useState(to);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <StaffButton variant="outline" className={className}>
                    <Calendar aria-hidden={true} className="size-4" />
                    {range}
                </StaffButton>
            </DialogTrigger>
            <DialogContent className={dialogClass}>
                <DialogTitle className={dialogTitleClass}>
                    Choose the dates
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    Leads count on the day they came in, quotations on the day
                    the owner approved them, payments on the day they were
                    confirmed, and projects on the day they were finished.
                </DialogDescription>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        router.get(
                            reports({ query: { from: first, to: last } }).url,
                            {},
                            { preserveScroll: true },
                        );
                    }}
                    className="flex flex-col gap-4"
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field id="report-from" label="From">
                            <input
                                id="report-from"
                                type="date"
                                required
                                max={last || today}
                                value={first}
                                onChange={(event) =>
                                    setFirst(event.target.value)
                                }
                                className={inputClass}
                            />
                        </Field>
                        <Field id="report-to" label="To">
                            <input
                                id="report-to"
                                type="date"
                                required
                                min={first}
                                max={today}
                                value={last}
                                onChange={(event) =>
                                    setLast(event.target.value)
                                }
                                className={inputClass}
                            />
                        </Field>
                    </div>
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <StaffButton
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Back
                        </StaffButton>
                        <StaffButton type="submit">Show</StaffButton>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

Reports.layout = {
    breadcrumbs: [{ title: 'Reports', href: reports() }],
};
