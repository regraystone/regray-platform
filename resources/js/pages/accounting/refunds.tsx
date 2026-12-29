import { Head, Link, router, useForm } from '@inertiajs/react';
import { LeaveDialog } from '@/components/staff/confirm-dialog';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { Undo2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Details } from '@/components/staff/details';
import { FileField } from '@/components/staff/file-field';
import { FileLinks } from '@/components/staff/file-links';
import { ViewInquiry } from '@/components/staff/inquiry-menu';
import { InquiryFilters, Options } from '@/components/staff/inquiry-table';
import { Paging } from '@/components/staff/paging';
import {
    NoMenu,
    RowMenu,
    ViewButton,
    ViewDialog,
    ViewItem,
    ViewSection,
} from '@/components/staff/row-actions';
import { statusTitleClass } from '@/components/staff/status-dialog';
import {
    Badge,
    captionClass,
    dialogClass,
    EmptyRow,
    Field,
    FieldError,
    inputClass,
    PageHead,
    StaffButton,
    staffButton,
    stickyBottom,
    stickyTop,
    thClass,
} from '@/components/staff/ui';
import {
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { refunds } from '@/routes/accounting';
import { useIsAdministrator } from '@/hooks/use-mine';
import { show } from '@/routes/accounting/inquiries';
import { show as ownerShow } from '@/routes/owner/inquiries';
import { online, store } from '@/routes/accounting/refunds';
import type { Option, Paging as PagingData } from '@/types/marketing';
import type { Payout, RefundListRow } from '@/types/payments';

type Filters = { q: string; status: string; sort: string };

type Props = {
    filters: Filters;
    statuses: Option[];
    sorts: Option[];
    rows: RefundListRow[];
    paging: PagingData;
    methods: Option[];
    today: string;
};

/** Paying back the refunds the owner approved. */
export default function Refunds({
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
            refunds({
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
            <Head title="Refunds" />
            <PageHead title="Refunds">
                Pay back the refunds the owner approved, and attach the proof.
            </PageHead>

            <InquiryFilters
                label="Search refunds"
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
                id="refunds"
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
                                    Reason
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
                                    Refund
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
                                <RefundRow
                                    key={row.id ?? `waiting-${row.reference}`}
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
                            ? 'No refund matches. Try another search or status.'
                            : 'Nothing here. Refunds show once the owner approves them.'}
                    </EmptyRow>
                )}
                <Paging paging={paging} list="refunds" />
            </div>
        </>
    );
}

function RefundRow({
    row,
    methods,
    today,
}: {
    row: RefundListRow;
    methods: Option[];
    today: string;
}) {
    const page = (useIsAdministrator() ? ownerShow : show)(row.reference, {
        query: { tab: 'payments' },
    });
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
            <td className={cell}>{row.reason}</td>
            <td className={cn(cell, 'text-right')}>{row.paid}</td>
            <td className={cn(cell, 'text-right font-semibold')}>
                {row.amount}
            </td>
            <td className={cell}>
                <Badge {...row.state} />
            </td>
            <td className={cell}>
                <div className="flex justify-end">
                    {row.payout ? (
                        <RefundActions
                            row={row}
                            refund={row.payout}
                            methods={methods}
                            today={today}
                        />
                    ) : (
                        // It has no refund yet, so there is only its inquiry to view.
                        <>
                            <ViewInquiry
                                reference={row.reference}
                                href={page}
                            />
                            <NoMenu />
                        </>
                    )}
                </div>
            </td>
        </tr>
    );
}

function RefundActions({
    row,
    refund,
    methods,
    today,
}: {
    row: RefundListRow;
    refund: Payout;
    methods: Option[];
    today: string;
}) {
    const isAdministrator = useIsAdministrator();
    const [open, setOpen] = useState<'view' | 'pay' | null>(null);
    const dots = useRef<HTMLButtonElement>(null);
    const name = `the refund of ${row.reference}`;
    const proofs = refund.parts.flatMap((part) => part.proof ?? []);

    return (
        <>
            <ViewButton name={name} onClick={() => setOpen('view')} />
            {row.can_pay ? (
                <RowMenu ref={dots} name={name}>
                    <DropdownMenuItem onSelect={() => setOpen('pay')}>
                        <Undo2 aria-hidden={true} /> Pay refund
                    </DropdownMenuItem>
                </RowMenu>
            ) : (
                <NoMenu />
            )}

            <ViewDialog
                open={open === 'view'}
                onOpenChange={(next) => !next && setOpen(null)}
                title={`Refund of ${refund.amount}`}
                badge={<Badge {...row.state} />}
                description={`${row.reference}, ${row.client}. ${row.title}.`}
                footer={
                    <>
                        <Link
                            href={(isAdministrator ? ownerShow : show)(
                                row.reference,
                                {
                                    query: { tab: 'payments' },
                                },
                            )}
                            className={staffButton({ variant: 'outline' })}
                        >
                            Open inquiry
                        </Link>
                        {row.can_pay ? (
                            <StaffButton onClick={() => setOpen('pay')}>
                                Pay refund
                            </StaffButton>
                        ) : (
                            <StaffButton
                                variant="outline"
                                onClick={() => setOpen(null)}
                            >
                                Close
                            </StaffButton>
                        )}
                    </>
                }
            >
                <Details
                    rows={[
                        ['Refund', refund.amount],
                        [
                            'Reason',
                            [row.reason, refund.reason]
                                .filter(Boolean)
                                .join('. '),
                        ],
                        ['Requested by', refund.requested],
                        ['Approved by', refund.decided],
                        ['The owner said', refund.decision_reason],
                        ['The client paid', refund.paid],
                        ['Still to pay back', refund.left],
                    ]}
                />
                {row.can_pay && (
                    <ViewSection title="How it goes back">
                        {refund.online.map((part, index) => (
                            <ViewItem
                                key={index}
                                title={part.how}
                                text={
                                    part.refused
                                        ? 'PayMongo refused it before'
                                        : 'Through PayMongo, the way it was paid'
                                }
                            >
                                <strong>{part.amount}</strong>
                            </ViewItem>
                        ))}
                        {refund.by_hand && (
                            <ViewItem
                                title="Bank transfer, check or cash"
                                text="Paid by Accounting, with proof"
                            >
                                <strong>{refund.by_hand}</strong>
                            </ViewItem>
                        )}
                    </ViewSection>
                )}
                <ViewSection title="Paid back so far">
                    {refund.parts.length === 0 && (
                        <p className="text-quiet">Nothing yet.</p>
                    )}
                    {refund.parts.map((part) => (
                        <ViewItem
                            key={part.id}
                            title={`${part.how}, ${part.when}`}
                            text={part.number && `Reference ${part.number}`}
                        >
                            <strong
                                className={cn(part.failed && 'line-through')}
                            >
                                {part.amount}
                            </strong>
                        </ViewItem>
                    ))}
                    {proofs.length > 0 && <FileLinks files={proofs} />}
                </ViewSection>
            </ViewDialog>
            {row.can_pay && (
                <PayRefundDialog
                    refund={refund}
                    methods={methods}
                    today={today}
                    open={open === 'pay'}
                    onClose={() => setOpen(null)}
                    onCloseAutoFocus={(event) => {
                        event.preventDefault();
                        dots.current?.focus();
                    }}
                />
            )}
        </>
    );
}

/** Sends one refund back: what was paid online through PayMongo, the rest by bank transfer, check or cash. */
function PayRefundDialog({
    refund,
    methods,
    today,
    open,
    onClose,
    onCloseAutoFocus,
}: {
    refund: Payout;
    methods: Option[];
    today: string;
    open: boolean;
    onClose: () => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const [sending, setSending] = useState(false);

    return (
        <LeaveDialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent
                onCloseAutoFocus={onCloseAutoFocus}
                className={cn(
                    dialogClass,
                    'grid-cols-[minmax(0,1fr)] gap-5 text-sm sm:max-w-[640px]',
                )}
            >
                <div className={stickyTop}>
                    <DialogTitle className={statusTitleClass}>
                        Pay refund
                    </DialogTitle>
                    <DialogDescription className="mt-1 text-neutral-950">
                        {refund.reference}, {refund.client}
                    </DialogDescription>
                </div>
                <dl className="flex flex-col">
                    {(
                        [
                            ['Refund approved', refund.amount],
                            ['Approved by', refund.decided ?? ''],
                            [
                                'Reason',
                                [
                                    refund.is_cancellation
                                        ? 'Cancellation'
                                        : 'Lower revision',
                                    refund.reason,
                                ]
                                    .filter(Boolean)
                                    .join('. '),
                            ],
                            ['The client paid', refund.paid],
                        ] as [string, string][]
                    ).map(([label, value]) => (
                        <div
                            key={label}
                            className="flex justify-between gap-3 border-b border-dashed border-neutral-200 py-2 last:border-b-0"
                        >
                            <dt className="shrink-0 text-quiet">{label}</dt>
                            <dd className="text-right font-semibold">
                                {value}
                            </dd>
                        </div>
                    ))}
                </dl>

                {refund.online.length > 0 && refund.online_total && (
                    <section className="flex flex-col gap-3 border-t border-neutral-200 pt-5">
                        <h3 className="flex justify-between gap-3 font-semibold">
                            1. Back through PayMongo
                            <span>{refund.online_total}</span>
                        </h3>
                        {refund.online.map((part, index) => (
                            <p key={index}>
                                <b className="block">{part.how}</b>
                                <span className="text-[13px] text-quiet">
                                    {part.paid}
                                </span>
                                {part.refused && (
                                    <span className="block text-[13px] text-red-700">
                                        PayMongo refused it before
                                    </span>
                                )}
                            </p>
                        ))}
                        <StaffButton
                            disabled={sending}
                            onClick={() =>
                                router.post(
                                    online(refund.id).url,
                                    {},
                                    {
                                        preserveScroll: true,
                                        onStart: () => setSending(true),
                                        onFinish: () => setSending(false),
                                    },
                                )
                            }
                        >
                            Send {refund.online_total} back
                        </StaffButton>
                        <p className="text-[13px] text-quiet">
                            PayMongo returns it to the same e-wallet or card. It
                            is recorded on its own once PayMongo confirms.
                        </p>
                    </section>
                )}

                {refund.by_hand && (
                    <ByHand
                        refund={refund}
                        amount={refund.by_hand}
                        isNumbered={refund.online.length > 0}
                        methods={methods}
                        today={today}
                        onClose={onClose}
                    />
                )}
            </DialogContent>
        </LeaveDialog>
    );
}

function ByHand({
    refund,
    amount,
    isNumbered,
    methods,
    today,
    onClose,
}: {
    refund: Payout;
    amount: string;
    isNumbered: boolean;
    methods: Option[];
    today: string;
    onClose: () => void;
}) {
    const form = useForm<{
        method: string;
        reference_number: string;
        paid_on: string;
        proof: File | null;
    }>({
        method: methods[0]?.value ?? '',
        reference_number: '',
        paid_on: today,
        proof: null,
    });
    const { data, setData, errors } = form;

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(store(refund.id), {
                    preserveScroll: true,
                    forceFormData: true,
                    onSuccess: unlessBlocked(onClose),
                });
            }}
            className="flex flex-col gap-4 border-t border-neutral-200 pt-5"
        >
            <h3 className="flex justify-between gap-3 font-semibold">
                {isNumbered && '2. '}By bank transfer, check or cash
                <span className="font-normal text-quiet">
                    {amount} still to pay
                </span>
            </h3>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="refund-amount"
                    label="Amount sent (₱)"
                    hint={
                        isNumbered ? 'What is left after PayMongo.' : undefined
                    }
                >
                    <input
                        id="refund-amount"
                        value={amount.replace('₱', '')}
                        readOnly
                        className={cn(inputClass, 'bg-neutral-50')}
                    />
                </Field>
                <Field
                    id="refund-method"
                    label="Sent with"
                    error={errors.method}
                >
                    <select
                        id="refund-method"
                        value={data.method}
                        onChange={(event) =>
                            setData('method', event.target.value)
                        }
                        className={inputClass}
                    >
                        {methods.map((method) => (
                            <option key={method.value} value={method.value}>
                                {method.label}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field
                    id="refund-number"
                    label="Reference number"
                    hint="Bank reference, check number or the receipt number for cash"
                    error={errors.reference_number}
                >
                    <input
                        id="refund-number"
                        required
                        maxLength={100}
                        value={data.reference_number}
                        onChange={(event) =>
                            setData('reference_number', event.target.value)
                        }
                        aria-invalid={!!errors.reference_number}
                        className={inputClass}
                    />
                </Field>
                <Field
                    id="refund-paid-on"
                    label="Date sent"
                    error={errors.paid_on}
                >
                    <input
                        id="refund-paid-on"
                        type="date"
                        required
                        max={today}
                        value={data.paid_on}
                        onChange={(event) =>
                            setData('paid_on', event.target.value)
                        }
                        aria-invalid={!!errors.paid_on}
                        className={inputClass}
                    />
                </Field>
            </div>
            <div className="flex flex-col gap-1.5">
                <span className={captionClass}>Proof</span>
                <FileField
                    label="Attach proof"
                    file={data.proof}
                    error={errors.proof}
                    onChange={(file) => {
                        form.clearErrors('proof');
                        setData('proof', file);
                    }}
                />
                <span className="text-[13px] text-quiet">
                    Transfer slip, photo of the check, or the receipt the client
                    signed for cash. Required.
                </span>
            </div>
            <p>
                {refund.is_cancellation
                    ? `When the whole ${refund.amount} is sent, the inquiry moves to Cancelled and the client is told in the chat and by email.`
                    : `When the whole ${refund.amount} is sent, the client is told in the chat and by email. The work goes on.`}
            </p>
            <FieldError
                message={(errors as Record<string, string | undefined>).refund}
            />
            <div
                className={cn(
                    stickyBottom,
                    'flex flex-col-reverse gap-2 border-t border-neutral-200 pt-5 sm:flex-row sm:justify-end',
                )}
            >
                <StaffButton variant="outline" onClick={onClose}>
                    Cancel
                </StaffButton>
                <StaffButton
                    type="submit"
                    disabled={form.processing || !data.proof}
                >
                    Record {amount} as sent
                </StaffButton>
            </div>
        </form>
    );
}

Refunds.layout = {
    breadcrumbs: [{ title: 'Refunds', href: refunds() }],
};
