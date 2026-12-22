import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { ArrowRight, Eye, FileSignature, TriangleAlert } from 'lucide-react';
import { useEffect } from 'react';
import type { ReactNode } from 'react';
import {
    ActionBar,
    Badge,
    EmptyRow,
    labelClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { checks as checksPage, inquiries } from '@/routes/records';
import { store } from '@/routes/records/checks';
import type { CheckItem, CheckLine, OrderCheck, Queue } from '@/types/records';

type Props = {
    queue: Queue;
    check: OrderCheck | null;
    record_url: string;
};

/** A paid order that the Records Coordinator checks before operations starts. */
export default function CheckPage({ queue, check, record_url }: Props) {
    const reference = check?.reference;

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Order checks', href: checksPage() },
                ...(reference && check
                    ? [{ title: reference, href: check.url }]
                    : []),
            ],
        });
    }, [reference, check]);

    if (!check) {
        return (
            <>
                <Head title="Order checks" />
                <PageHead title="Order checks">
                    A paid order appears here once Accounting confirms its
                    initial payment.
                </PageHead>
                <div className="rounded-md border border-neutral-200">
                    <EmptyRow>
                        No orders to check.{' '}
                        <Link href={inquiries()} className="underline">
                            See the inquiries
                        </Link>{' '}
                        you checked before.
                    </EmptyRow>
                </div>
            </>
        );
    }

    // A new checklist for each order.
    return (
        <Checklist key={check.reference} {...{ queue, check, record_url }} />
    );
}

function Checklist({
    queue,
    check,
    record_url,
}: Props & { check: OrderCheck }) {
    const form = useForm<{ checks: string[]; note: string }>({
        checks: [],
        note: '',
    });
    const { data, setData, errors } = form;
    const isOpen = !check.verified && !check.blocker;
    const ticked = (key: string) => !isOpen || data.checks.includes(key);
    const done = check.checks.filter((line) => ticked(line.key)).length;
    const isReady = isOpen && done === check.checks.length;

    const approve = () =>
        form.submit(store(check.reference), { preserveScroll: true });

    const next = queue.next && (
        <Link href={queue.next} className={staffButton({ variant: 'outline' })}>
            <ArrowRight aria-hidden={true} className="size-4" />
            Next order
        </Link>
    );

    return (
        <>
            <Head title={`Check ${check.reference}`} />
            <PageHead
                title={`Check ${check.reference}`}
                badge={<Badge {...check.status} />}
                plain
                action={
                    <div className="flex items-center gap-3">
                        {queue.position && (
                            <span className="text-sm text-quiet">
                                {queue.position} of {queue.total} waiting
                            </span>
                        )}
                        {next}
                    </div>
                }
            >
                {check.title}, for {check.client}.
                {check.paid && ` ${check.paid}.`}
            </PageHead>

            <p className="mt-4 flex items-center gap-3 rounded-md border border-sky-100 bg-sky-50 px-4 py-3.5 text-sm lg:mt-0 lg:mb-6 lg:px-5">
                <Eye aria-hidden={true} className="size-5 shrink-0" />
                You check the order. You cannot change its details, files,
                quotation or payments.
            </p>

            <div className="mt-6 grid gap-6 pb-28 lg:mt-0 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start lg:pb-0">
                <div className="flex min-w-0 flex-col gap-6">
                    <Panel
                        boxed
                        title="Checklist"
                        aside={
                            <span className="font-semibold text-neutral-950">
                                {done} of {check.checks.length} checked
                            </span>
                        }
                    >
                        <ul className="divide-y divide-dashed divide-neutral-200 px-4 lg:px-5">
                            {check.checks.map((line) => (
                                <CheckRow
                                    key={line.key}
                                    line={line}
                                    checked={ticked(line.key)}
                                    disabled={!isOpen}
                                    onChange={(on) =>
                                        setData(
                                            'checks',
                                            on
                                                ? [...data.checks, line.key]
                                                : data.checks.filter(
                                                      (key) => key !== line.key,
                                                  ),
                                        )
                                    }
                                />
                            ))}
                        </ul>
                        {errors.checks && (
                            <p
                                role="alert"
                                className="px-5 pb-4 text-[13px] font-medium text-red-700"
                            >
                                {errors.checks}
                            </p>
                        )}
                    </Panel>

                    <Items items={check.items} />
                </div>

                <div className="flex flex-col gap-6">
                    <section
                        aria-labelledby="approve"
                        className="flex flex-col gap-4 rounded-md border border-neutral-900 p-5 ring-1 ring-neutral-900 lg:p-6"
                    >
                        <h2
                            id="approve"
                            className="text-xl font-semibold tracking-[-0.02em]"
                        >
                            {check.verified
                                ? 'Order approved'
                                : 'Approve the order'}
                        </h2>
                        {check.verified ? (
                            <>
                                <p className="text-sm">
                                    {check.verified.by} approved it on{' '}
                                    {check.verified.when}. It moved to For job
                                    order.
                                </p>
                                {check.verified.note && (
                                    <div>
                                        <p className={labelClass}>
                                            Note for operations
                                        </p>
                                        <p className="mt-1.5 text-sm whitespace-pre-line">
                                            {check.verified.note}
                                        </p>
                                    </div>
                                )}
                            </>
                        ) : (
                            <>
                                <div className="flex flex-col gap-1.5">
                                    <label
                                        htmlFor="note"
                                        className={labelClass}
                                    >
                                        Note for operations
                                    </label>
                                    <textarea
                                        id="note"
                                        rows={4}
                                        maxLength={1000}
                                        disabled={!isOpen}
                                        value={data.note}
                                        placeholder="Optional"
                                        onChange={(event) =>
                                            setData('note', event.target.value)
                                        }
                                        aria-invalid={!!errors.note}
                                        className="block w-full resize-y border border-neutral-300 px-3 py-2 text-base outline-none placeholder:text-quiet focus:border-neutral-950 focus:ring-1 focus:ring-neutral-950 disabled:bg-neutral-100 lg:text-sm"
                                    />
                                    <p className="text-[13px] text-quiet">
                                        Only operations can read this. Sales,
                                        Accounting and the client cannot.
                                    </p>
                                    {errors.note && (
                                        <p
                                            role="alert"
                                            className="text-[13px] font-medium text-red-700"
                                        >
                                            {errors.note}
                                        </p>
                                    )}
                                </div>
                                <StaffButton
                                    className="hidden lg:inline-flex"
                                    disabled={!isReady || form.processing}
                                    onClick={approve}
                                >
                                    Approve order
                                </StaffButton>
                                <p
                                    className={cn(
                                        'text-[13px]',
                                        check.blocker
                                            ? 'font-semibold text-amber-800'
                                            : 'text-quiet',
                                    )}
                                >
                                    {check.blocker ??
                                        (isReady
                                            ? 'The order then moves to For job order, and operations starts.'
                                            : `Check ${check.checks.length - done === 1 ? 'the last item' : 'every item'} to continue. The order then moves to For job order.`)}
                                </p>
                            </>
                        )}
                    </section>

                    <Panel boxed title="Money" bodyClassName="px-5 py-2">
                        <dl className="divide-y divide-dashed divide-neutral-200 text-sm">
                            <Row label="Total" strong>
                                {check.money.total}
                            </Row>
                            <Row label="Received">{check.money.received}</Row>
                            <Row label="Balance">{check.money.balance}</Row>
                            {check.money.status && (
                                <Row label="Payment status">
                                    {check.money.status}
                                </Row>
                            )}
                        </dl>
                    </Panel>

                    <Panel
                        boxed
                        title="Approval given outside the app"
                        bodyClassName="flex flex-col items-start gap-4 p-5"
                    >
                        <p className="text-sm">
                            For a client who approves by phone or on paper.
                            Proof is required.
                        </p>
                        <Link
                            href={record_url}
                            className={staffButton({ variant: 'outline' })}
                        >
                            <FileSignature
                                aria-hidden={true}
                                className="size-4"
                            />
                            Record an approval
                        </Link>
                    </Panel>
                </div>
            </div>

            <ActionBar>
                {isOpen ? (
                    <StaffButton
                        size="bar"
                        disabled={!isReady || form.processing}
                        onClick={approve}
                    >
                        Approve order
                    </StaffButton>
                ) : (
                    next && <div className="[&>a]:w-full">{next}</div>
                )}
                {queue.position && (
                    <p className="text-center text-[13px] text-quiet">
                        {queue.position} of {queue.total} waiting
                    </p>
                )}
            </ActionBar>
        </>
    );
}

function CheckRow({
    line,
    checked,
    disabled,
    onChange,
}: {
    line: CheckLine;
    checked: boolean;
    disabled: boolean;
    onChange: (on: boolean) => void;
}) {
    const id = `check-${line.key}`;
    const isFile = line.link.url.startsWith('http');

    return (
        <li className="flex items-start gap-3 py-4">
            <input
                id={id}
                type="checkbox"
                checked={checked}
                disabled={disabled}
                onChange={(event) => onChange(event.target.checked)}
                className="mt-0.5 size-5 shrink-0 cursor-pointer accent-neutral-900 disabled:cursor-default"
            />
            <div className="min-w-0 flex-1">
                <label
                    htmlFor={id}
                    className="block cursor-pointer text-[15px] font-semibold lg:text-sm"
                >
                    {line.title}
                </label>
                <p className="mt-0.5 text-[13px] text-quiet">{line.detail}</p>
                {line.warning && (
                    <p className="mt-1.5 flex items-center gap-1.5 text-[13px] font-semibold text-amber-800">
                        <TriangleAlert
                            aria-hidden={true}
                            className="size-4 shrink-0"
                        />
                        {line.warning}
                    </p>
                )}
            </div>
            <Open
                url={line.link.url}
                isFile={isFile}
                label={`${line.link.label}, ${line.title}`}
            >
                {line.link.label}
            </Open>
        </li>
    );
}

/** Opens a page of the inquiry, a file, or the items below. */
function Open({
    url,
    isFile,
    label,
    children,
}: {
    url: string;
    isFile: boolean;
    label: string;
    children: ReactNode;
}) {
    const className =
        'shrink-0 self-center py-2 text-sm font-semibold underline underline-offset-4 hover:text-neutral-600';

    return url.startsWith('/') ? (
        <Link href={url} aria-label={label} className={className}>
            {children}
        </Link>
    ) : (
        <a
            href={url}
            aria-label={label}
            className={className}
            {...(isFile ? { target: '_blank', rel: 'noreferrer' } : {})}
        >
            {children}
        </a>
    );
}

function Items({ items }: { items: CheckItem[] }) {
    return (
        <Panel boxed id="items" title="Items">
            {items.length === 0 ? (
                <EmptyRow>The approved quotation has no items.</EmptyRow>
            ) : (
                <>
                    <table className="hidden w-full table-fixed border-collapse lg:table">
                        <thead>
                            <tr className="border-b border-neutral-200">
                                <th
                                    scope="col"
                                    className={cn(thClass, 'w-[36%] pl-5')}
                                >
                                    Project
                                </th>
                                <th scope="col" className={thClass}>
                                    Stone
                                </th>
                                <th
                                    scope="col"
                                    className={cn(thClass, 'w-[14%]')}
                                >
                                    Size
                                </th>
                                <th
                                    scope="col"
                                    className={cn(thClass, 'w-[18%] pr-5')}
                                >
                                    Stock
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-neutral-200">
                            {items.map((item) => (
                                <tr key={item.id}>
                                    <td className="py-3 pr-3 pl-5">
                                        <div className="flex items-center gap-3">
                                            <Photo item={item} />
                                            <div className="min-w-0">
                                                <p className="truncate font-semibold">
                                                    {item.project}
                                                </p>
                                                {item.service && (
                                                    <p className="truncate text-[13px] text-quiet">
                                                        {item.service}
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    </td>
                                    <td className="p-3">
                                        <p className="font-semibold">
                                            {item.name}
                                        </p>
                                        {item.details && (
                                            <p className="text-[13px] text-quiet">
                                                {item.details}
                                            </p>
                                        )}
                                    </td>
                                    <td className="p-3">{item.quantity}</td>
                                    <td className="py-3 pr-5 pl-3">
                                        <Stock item={item} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <ul className="divide-y divide-neutral-200 lg:hidden">
                        {items.map((item) => (
                            <li key={item.id} className="flex gap-3 p-4">
                                <Photo item={item} />
                                <div className="min-w-0 flex-1">
                                    <p className="font-semibold">
                                        {item.project}
                                    </p>
                                    <p className="text-[13px] text-quiet">
                                        {item.name}
                                        {item.details &&
                                            `, ${item.details}`}.{' '}
                                        {item.quantity}
                                    </p>
                                    <div className="mt-2">
                                        <Stock item={item} />
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </Panel>
    );
}

function Photo({ item }: { item: CheckItem }) {
    return item.photo ? (
        <img
            src={item.photo}
            alt=""
            className="size-12 shrink-0 rounded-md object-cover"
        />
    ) : (
        <span
            aria-hidden={true}
            className="size-12 shrink-0 rounded-md bg-neutral-100"
        />
    );
}

function Stock({ item }: { item: CheckItem }) {
    return (
        <>
            <Badge label={item.stock.label} tone={item.stock.tone} />
            {item.stock.note && (
                <span className="mt-1 block text-[13px] text-quiet">
                    {item.stock.note}
                </span>
            )}
        </>
    );
}

function Row({
    label,
    strong = false,
    children,
}: {
    label: string;
    strong?: boolean;
    children: ReactNode;
}) {
    return (
        <div className="flex items-baseline justify-between gap-3 py-2.5">
            <dt className="text-quiet">{label}</dt>
            <dd className={cn('text-right', strong && 'text-base font-bold')}>
                {children}
            </dd>
        </div>
    );
}

CheckPage.layout = {
    breadcrumbs: [{ title: 'Order checks', href: checksPage() }],
};
