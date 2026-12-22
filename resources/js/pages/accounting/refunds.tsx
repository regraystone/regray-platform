import { Head, Link, router, useForm } from '@inertiajs/react';
import { Clock, Undo2, Wallet } from 'lucide-react';
import { useState } from 'react';
import { FileField } from '@/components/staff/file-field';
import { FileLinks } from '@/components/staff/file-links';
import { Figure } from '@/components/staff/figure';
import { Paging } from '@/components/staff/paging';
import {
    Badge,
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { refunds } from '@/routes/accounting';
import { show } from '@/routes/accounting/inquiries';
import { online, store } from '@/routes/accounting/refunds';
import type { Option, Paging as PagingData } from '@/types/marketing';
import type { Payout, RefundCard, Tile } from '@/types/payments';

type Props = {
    tiles: Tile[];
    to_pay: RefundCard[];
    /** Lower revisions the client has not approved yet. */
    coming: {
        reference: string;
        client: string;
        name: string;
        amount: string;
    }[];
    paid: RefundCard[];
    paging: PagingData;
    /** The one that is open. */
    refund: Payout | null;
    methods: Option[];
    today: string;
};

const icons = [Wallet, Clock, Undo2];

export default function Refunds({
    tiles,
    to_pay,
    coming,
    paid,
    paging,
    refund,
    methods,
    today,
}: Props) {
    return (
        <>
            <Head title="Refunds" />
            <PageHead title="Refunds">
                Pay back what the owner approved, then attach the proof.
            </PageHead>

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-3 lg:gap-4">
                {tiles.map((tile, index) => (
                    <Figure
                        key={tile.label}
                        title={tile.label}
                        icon={icons[index] ?? Wallet}
                        value={tile.value}
                        className="max-lg:first:col-span-2"
                    >
                        {tile.note}
                    </Figure>
                ))}
            </div>

            <div
                className={cn(
                    'flex flex-col gap-6 lg:mt-6',
                    refund &&
                        'lg:grid lg:grid-cols-[minmax(0,1fr)_380px] lg:items-start',
                )}
            >
                {refund && (
                    <PayBack
                        // Starts over once a part of it is sent.
                        key={`${refund.id}-${refund.parts.length}`}
                        refund={refund}
                        methods={methods}
                        today={today}
                    />
                )}
                <div className="flex min-w-0 flex-col gap-6 lg:order-first">
                    <Panel title="To pay">
                        {to_pay.length === 0 ? (
                            <EmptyRow>
                                Nothing to pay back. A refund shows here once
                                the owner approves it.
                            </EmptyRow>
                        ) : (
                            <ul className="divide-y divide-neutral-200">
                                {to_pay.map((row) => (
                                    <li key={row.id}>
                                        <Link
                                            href={refunds({
                                                query: { refund: row.id },
                                            })}
                                            preserveScroll
                                            aria-current={
                                                row.id === refund?.id
                                                    ? 'true'
                                                    : undefined
                                            }
                                            className="flex items-start justify-between gap-3 px-4 py-3 outline-none hover:bg-neutral-50 focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-inset aria-[current]:bg-neutral-100 lg:px-5"
                                        >
                                            <span className="min-w-0">
                                                <span className="block font-semibold">
                                                    {row.reference},{' '}
                                                    {row.client}
                                                </span>
                                                <span className="block text-[13px] text-quiet">
                                                    {row.title}, approved{' '}
                                                    {row.approved}
                                                </span>
                                            </span>
                                            <span className="flex shrink-0 flex-col items-end gap-1.5">
                                                <span className="font-semibold">
                                                    {row.amount}
                                                </span>
                                                <Badge {...row.state} />
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>

                    {coming.length > 0 && (
                        <Panel title="Waiting for the client">
                            <ul className="divide-y divide-neutral-200">
                                {coming.map((row) => (
                                    <li
                                        key={row.reference}
                                        className="flex items-start justify-between gap-3 px-4 py-3 lg:px-5"
                                    >
                                        <span className="min-w-0">
                                            <Link
                                                href={show(row.reference)}
                                                className="block font-semibold hover:underline"
                                            >
                                                {row.reference}, {row.client}
                                            </Link>
                                            <span className="block text-[13px] text-quiet">
                                                Client to approve {row.name},
                                                which lowers the total
                                            </span>
                                        </span>
                                        <span className="shrink-0 font-semibold">
                                            {row.amount}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            <p className="border-t border-neutral-200 px-4 py-4 text-[13px] text-quiet lg:px-5">
                                Pay this after the client approves the revision.
                                The work continues.
                            </p>
                        </Panel>
                    )}

                    <div id="paid" className="scroll-mt-20">
                        <Panel title="Paid back">
                            {paid.length === 0 ? (
                                <EmptyRow>No refunds paid yet.</EmptyRow>
                            ) : (
                                <ul className="divide-y divide-neutral-200">
                                    {paid.map((row) => (
                                        <li
                                            key={row.id}
                                            className="flex items-start justify-between gap-3 px-4 py-3 lg:px-5"
                                        >
                                            <span className="min-w-0">
                                                <Link
                                                    href={show(row.reference)}
                                                    className="block font-semibold hover:underline"
                                                >
                                                    {row.reference},{' '}
                                                    {row.client}
                                                </Link>
                                                <span className="block text-[13px] text-quiet">
                                                    {row.paid}, {row.how}
                                                </span>
                                            </span>
                                            <span className="shrink-0">
                                                {row.amount}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <Paging paging={paging} list="paid" />
                        </Panel>
                    </div>
                </div>
            </div>
        </>
    );
}

/** Sends one refund back: through PayMongo first, and the rest by hand. */
function PayBack({
    refund,
    methods,
    today,
}: {
    refund: Payout;
    methods: Option[];
    today: string;
}) {
    const [sending, setSending] = useState(false);
    const sent = refund.parts.filter((part) => !part.failed);

    return (
        <section
            aria-labelledby="pay-back"
            className="flex min-w-0 flex-col gap-5 rounded-md border border-neutral-900 p-4 ring-1 ring-neutral-900 lg:p-6"
        >
            <div>
                <h2
                    id="pay-back"
                    className="text-xl font-semibold tracking-[-0.02em]"
                >
                    Pay back {refund.client}
                </h2>
                <p className="mt-1 text-[13px] text-quiet">
                    <Link
                        href={show(refund.reference)}
                        className="underline underline-offset-2"
                    >
                        {refund.reference}
                    </Link>
                    , {refund.why.toLowerCase()}
                    {refund.decided && `, approved by ${refund.decided}`}
                </p>
            </div>
            <div>
                <p>Still to pay</p>
                <p className="font-display text-[30px] leading-10 font-semibold tracking-[-0.03em]">
                    {refund.left}
                </p>
            </div>

            {sent.length > 0 && (
                <ul className="flex flex-col gap-3 border-t border-neutral-200 pt-5">
                    {sent.map((part) => (
                        <li key={part.id} className="flex flex-col gap-2">
                            <span className="flex justify-between gap-3">
                                <span>
                                    <span className="block font-semibold">
                                        {part.how}
                                    </span>
                                    <span className="block text-[13px] text-quiet">
                                        {part.when}
                                    </span>
                                </span>
                                <span className="font-semibold">
                                    {part.amount}
                                </span>
                            </span>
                            {part.proof && <FileLinks files={[part.proof]} />}
                        </li>
                    ))}
                </ul>
            )}

            {refund.online.length > 0 && (
                <div className="flex flex-col gap-3 border-t border-neutral-200 pt-5">
                    {refund.online.map((part, index) => (
                        <p key={index} className="flex justify-between gap-3">
                            <span className="font-semibold">
                                Back to {part.how}
                                {part.refused && (
                                    <span className="block text-[13px] font-normal text-red-700">
                                        PayMongo refused it before
                                    </span>
                                )}
                            </span>
                            <strong className="font-semibold">
                                {part.amount}
                            </strong>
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
                        Refund through PayMongo
                    </StaffButton>
                    <p className="text-[13px] text-quiet">
                        It goes back to the same card, e-wallet or bank it came
                        from. PayMongo sends the proof.
                    </p>
                </div>
            )}

            {refund.by_hand && (
                <ByHand
                    id={refund.id}
                    amount={refund.by_hand}
                    methods={methods}
                    today={today}
                />
            )}
        </section>
    );
}

function ByHand({
    id,
    amount,
    methods,
    today,
}: {
    id: number;
    amount: string;
    methods: Option[];
    today: string;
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
                form.submit(store(id), { preserveScroll: true });
            }}
            className="flex flex-col gap-4 border-t border-neutral-200 pt-5"
        >
            <p className="flex justify-between gap-3 font-semibold">
                By bank transfer or check <span>{amount}</span>
            </p>
            <fieldset className="flex gap-2">
                <legend className="sr-only">How it is sent</legend>
                {methods.map((method) => (
                    <label
                        key={method.value}
                        className={staffButton({
                            variant:
                                data.method === method.value
                                    ? 'solid'
                                    : 'outline',
                            size: 'tap',
                            className:
                                'flex-1 has-focus-visible:ring-2 has-focus-visible:ring-neutral-950 has-focus-visible:ring-offset-2',
                        })}
                    >
                        <input
                            type="radio"
                            name="refund-method"
                            value={method.value}
                            checked={data.method === method.value}
                            onChange={() => setData('method', method.value)}
                            className="sr-only"
                        />
                        {method.label}
                    </label>
                ))}
            </fieldset>
            <Field
                id="refund-number"
                label={
                    data.method === 'check'
                        ? 'Check number'
                        : 'Reference number'
                }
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
            <Field id="paid_on" label="Date sent" error={errors.paid_on}>
                <input
                    id="paid_on"
                    type="date"
                    required
                    max={today}
                    value={data.paid_on}
                    onChange={(event) => setData('paid_on', event.target.value)}
                    aria-invalid={!!errors.paid_on}
                    className={inputClass}
                />
            </Field>
            <FileField
                label="Add the proof"
                file={data.proof}
                error={errors.proof}
                onChange={(file) => {
                    form.clearErrors('proof');
                    setData('proof', file);
                }}
            />
            <StaffButton
                type="submit"
                variant="outline"
                disabled={form.processing}
            >
                Record {amount} as sent
            </StaffButton>
        </form>
    );
}

Refunds.layout = {
    breadcrumbs: [{ title: 'Refunds', href: refunds() }],
};
