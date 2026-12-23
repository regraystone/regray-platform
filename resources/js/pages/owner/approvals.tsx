import { Head, setLayoutProps, useForm, usePage } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    decisionBox,
    decisionGrid,
    DialogButtons,
    NextInLine,
    NextWaiting,
    Rows,
    sheetClass,
    WaitingCount,
    WaitingQueue,
} from '@/components/staff/decision-parts';
import { ProjectPhoto } from '@/components/staff/project-photo';
import { RefundDecision } from '@/components/staff/refund-decision';
import {
    ActionBar,
    Badge,
    EmptyRow,
    Field,
    inputClass,
    dialogClass,
    dialogTitleClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
    thClass,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { approvals } from '@/routes/owner';
import { decide } from '@/routes/owner/approvals';
import type { StaffShared } from '@/types/marketing';
import type { ApprovalCard, ApprovalDetail, RefundDetail } from '@/types/owner';

type Props = {
    waiting: ApprovalCard[];
    /** The one that is open: a quotation, or a refund. */
    quotation: ApprovalDetail | null;
    refund: RefundDetail | null;
};

export default function Approvals({ waiting, quotation, refund }: Props) {
    const isOwner =
        (usePage().props.staff as StaffShared | null)?.role === 'Owner';
    const open = quotation ?? refund;
    const url = open?.url;
    const title = open && `${open.reference}${refund ? ' refund' : ''}`;
    const items = waiting.map((card) => ({
        ...card,
        heading: shortHeading(card),
        who: [card.client, card.by && `by ${card.by}`]
            .filter(Boolean)
            .join(', '),
        amount: card.total,
    }));

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Approvals', href: approvals() },
                ...(title && url ? [{ title, href: url }] : []),
            ],
        });
    }, [title, url]);

    return (
        <>
            <Head title="Approvals" />
            <PageHead
                title="Approvals"
                badge={<WaitingCount count={waiting.length} />}
                action={
                    <NextWaiting
                        items={items}
                        url={url}
                        label="Next approval"
                    />
                }
                keepAction
            >
                Quotations and refunds go on only after you,{' '}
                {isOwner ? 'your backup' : 'the owner'} or the Administrator
                approves them.
            </PageHead>

            {open === null ? (
                <div className="rounded-md border border-neutral-200">
                    <EmptyRow>
                        Nothing waits for you. New quotations and refund
                        requests from Sales show here.
                    </EmptyRow>
                </div>
            ) : (
                <div className={decisionGrid}>
                    <WaitingQueue items={items} url={url} />
                    {quotation && (
                        <Decision
                            // A version Sales sends again starts with an empty reason.
                            key={`${quotation.id}-${quotation.version}`}
                            quotation={quotation}
                        />
                    )}
                    {refund && (
                        <RefundDecision key={refund.url} refund={refund} />
                    )}
                </div>
            )}

            <NextInLine items={items} url={url} />
        </>
    );
}

/** One quotation: what is in it, and the owner's answer. */
function Decision({ quotation }: { quotation: ApprovalDetail }) {
    const { name, letter } = quotation;
    const reason = useRef<HTMLTextAreaElement>(null);
    const [asking, setAsking] = useState<'approve' | 'return' | null>(null);
    const form = useForm({
        decision: '',
        reason: '',
        version: quotation.version,
    });

    const send = (decision: 'approved' | 'returned') => {
        form.transform((data) => ({ ...data, decision }));
        form.submit(decide(quotation.id), {
            onError: () => reason.current?.focus(),
        });
    };
    const giveBack = () => {
        if (form.data.reason.trim() === '') {
            form.setError('reason', 'Write what Sales has to change.');
            reason.current?.focus();

            return;
        }

        send('returned');
    };

    const viewQuotation = (className?: string) =>
        letter && (
            <a
                href={letter.url}
                target="_blank"
                rel="noopener noreferrer"
                className={cn(
                    staffButton({ variant: 'outline', size: 'tap' }),
                    className,
                )}
            >
                <FileText aria-hidden={true} className="size-4" />
                View quotation
            </a>
        );
    const projects = quotation.items.length;

    return (
        <>
            <div className="flex min-w-0 flex-col gap-5 max-lg:contents">
                <section
                    aria-labelledby="quotation-title"
                    className="flex items-start justify-between gap-4 max-lg:order-1 lg:border-b lg:border-neutral-200 lg:pb-5"
                >
                    <div className="min-w-0 flex-1">
                        <div className="flex items-center justify-between gap-3">
                            <Badge label={quotation.kind} tone="violet" />
                            <p className="text-[13px] text-quiet lg:hidden">
                                Waiting {quotation.waiting}
                            </p>
                        </div>
                        <h2
                            id="quotation-title"
                            className="mt-2.5 text-xl leading-tight font-bold tracking-[-0.03em] lg:text-[22px]"
                        >
                            {quotation.heading}
                        </h2>
                        <p className="mt-0.5 text-sm text-quiet">
                            For {quotation.client}
                            {quotation.by && ` · by ${quotation.by}`}
                            <span className="max-lg:hidden">
                                {quotation.sent &&
                                    ` · sent ${quotation.sent}`}{' '}
                                · waiting {quotation.waiting}
                            </span>
                        </p>
                    </div>
                    {viewQuotation('shrink-0 max-lg:hidden')}
                </section>

                <div className="flex min-w-0 flex-col gap-5 max-lg:order-3">
                    {quotation.before && (
                        <Panel
                            boxed
                            title={`What changed from ${quotation.before}`}
                        >
                            <Changes quotation={quotation} />
                        </Panel>
                    )}

                    <Panel
                        boxed
                        title="Projects in this quotation"
                        aside={
                            <span className="text-[13px] text-quiet">
                                {projects}{' '}
                                {projects === 1 ? 'project' : 'projects'}
                            </span>
                        }
                    >
                        {quotation.is_upload && (
                            <p className="border-b border-neutral-200 px-4 py-3 text-quiet lg:px-5">
                                Sales uploaded a finished quotation. Its prices
                                are in the letter.
                            </p>
                        )}
                        <ul className="divide-y divide-neutral-200">
                            {quotation.items.map((item, index) => (
                                <li
                                    key={index}
                                    className="flex items-center gap-3 px-4 py-3.5 lg:gap-3.5 lg:px-5"
                                >
                                    <ProjectPhoto
                                        src={item.photo}
                                        className="size-12 lg:size-14"
                                    />
                                    <div className="min-w-0 flex-1">
                                        <p className="font-semibold">
                                            {item.project}
                                        </p>
                                        <p className="text-[13px] text-quiet">
                                            {item.text}
                                        </p>
                                    </div>
                                    <div className="flex flex-col items-end gap-1.5 lg:flex-row lg:items-center lg:gap-3.5">
                                        {item.preorder && (
                                            <span className="max-lg:order-last">
                                                <Badge
                                                    label="Preorder"
                                                    tone="green"
                                                />
                                            </span>
                                        )}
                                        {item.amount && (
                                            <p className="text-right font-semibold lg:min-w-24">
                                                {item.amount}
                                            </p>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </Panel>

                    <section
                        aria-labelledby="note-from-sales"
                        className="flex flex-col gap-3 rounded-md border border-neutral-200 px-4 py-3.5 lg:px-5 lg:py-[18px]"
                    >
                        <h2
                            id="note-from-sales"
                            className="font-sans text-base leading-snug font-semibold"
                        >
                            Note from Sales
                        </h2>
                        <div className="flex gap-3">
                            {quotation.by && (
                                <span
                                    aria-hidden={true}
                                    className="grid size-8 shrink-0 place-items-center rounded-full bg-neutral-200 text-[11px] font-bold max-lg:hidden"
                                >
                                    {initials(quotation.by)}
                                </span>
                            )}
                            <div className="min-w-0">
                                {quotation.revision_reason && (
                                    <p className="whitespace-pre-line">
                                        <strong>Why it was revised:</strong>{' '}
                                        {quotation.revision_reason}
                                    </p>
                                )}
                                {quotation.note ? (
                                    <p
                                        className={cn(
                                            'whitespace-pre-line',
                                            quotation.revision_reason &&
                                                'mt-1.5',
                                        )}
                                    >
                                        {quotation.note}
                                    </p>
                                ) : (
                                    !quotation.revision_reason && (
                                        <p>No note.</p>
                                    )
                                )}
                                <p className="mt-1.5 text-[13px] text-quiet">
                                    {[quotation.by, quotation.sent]
                                        .filter(Boolean)
                                        .join(', ')}
                                    .
                                </p>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            <section
                aria-labelledby="decision"
                className={cn(decisionBox, 'max-lg:order-2')}
            >
                <div>
                    <h2
                        id="decision"
                        className="text-xs leading-4 font-bold tracking-[0.05em] uppercase"
                    >
                        Your decision
                    </h2>
                    <p className="mt-2 font-display text-[28px] leading-[1.1] font-semibold tracking-[-0.04em] lg:mt-2.5 lg:text-[32px]">
                        {quotation.total}
                    </p>
                    <p className="mt-0.5 text-[13px] text-quiet">
                        Total, VAT included
                    </p>
                </div>
                <Rows
                    rows={quotation.cost.map((row) => [row.label, row.amount])}
                    className="border-t border-neutral-200 pt-1.5 lg:pt-2"
                />
                <Rows
                    rows={[
                        [quotation.initial.label, quotation.initial.amount],
                        ['Balance', quotation.balance],
                        [
                            'Valid for',
                            `${quotation.valid_days} ${quotation.valid_days === 1 ? 'day' : 'days'}`,
                        ],
                    ]}
                    className="rounded-md bg-neutral-100 px-3 py-1.5 lg:px-3.5 lg:py-2"
                />
                {quotation.effect && (
                    <section
                        aria-labelledby="already-paid"
                        className="rounded-md border border-neutral-200 px-3.5 py-2"
                    >
                        <h3
                            id="already-paid"
                            className="pt-1.5 text-sm font-semibold"
                        >
                            The client already paid
                        </h3>
                        <Rows
                            rows={[
                                ['Paid so far', quotation.effect.paid],
                                [
                                    quotation.effect.label,
                                    quotation.effect.amount,
                                ],
                                ['New balance', quotation.effect.balance],
                            ]}
                        />
                    </section>
                )}
                {viewQuotation('w-full lg:hidden')}
                <div className="flex flex-col gap-2 max-lg:hidden">
                    <StaffButton
                        size="bar"
                        onClick={() => setAsking('approve')}
                    >
                        Approve {name}
                    </StaffButton>
                    <StaffButton
                        variant="outline"
                        size="bar"
                        onClick={() => setAsking('return')}
                    >
                        Return to Sales
                    </StaffButton>
                </div>
                <p className="-mt-1 text-[13px] text-quiet max-lg:hidden">
                    Each asks you to confirm in a window first.
                </p>
                <p className="text-[13px] text-quiet lg:hidden">
                    Approve and Return, below, each ask you to confirm in a
                    window first.
                </p>
            </section>

            <Dialog
                open={asking === 'approve'}
                onOpenChange={(open) => !open && setAsking(null)}
            >
                <DialogContent className={cn(dialogClass, sheetClass)}>
                    <DialogTitle className={dialogTitleClass}>
                        Approve {quotation.reference}, quotation {name}?
                    </DialogTitle>
                    <DialogDescription className="text-sm text-neutral-700">
                        {quotation.client} sees {name} right away and can accept
                        it. The inquiry moves to Quoted.
                    </DialogDescription>
                    <Rows
                        rows={[
                            ['Total, VAT included', quotation.total],
                            [quotation.initial.label, quotation.initial.amount],
                            [
                                'Valid for',
                                `${quotation.valid_days} ${quotation.valid_days === 1 ? 'day' : 'days'}`,
                            ],
                        ]}
                        className="rounded-md bg-neutral-100 px-3.5 py-1.5"
                    />
                    <DialogButtons
                        confirm={`Approve ${name}`}
                        disabled={form.processing}
                        onConfirm={() => send('approved')}
                        onCancel={() => setAsking(null)}
                    />
                </DialogContent>
            </Dialog>

            <Dialog
                open={asking === 'return'}
                onOpenChange={(open) => !open && setAsking(null)}
            >
                <DialogContent
                    className={cn(dialogClass, sheetClass)}
                    onOpenAutoFocus={(event) => {
                        event.preventDefault();
                        reason.current?.focus();
                    }}
                >
                    <DialogTitle className={dialogTitleClass}>
                        Return {name} to Sales?
                    </DialogTitle>
                    <DialogDescription className="text-sm text-neutral-700">
                        {quotation.by ?? 'Sales'} gets it back with your reason.{' '}
                        {quotation.client} sees nothing until Sales sends it
                        again.
                    </DialogDescription>
                    <Field
                        id="reason"
                        label="What Sales has to change"
                        error={form.errors.reason}
                    >
                        <textarea
                            ref={reason}
                            id="reason"
                            rows={4}
                            maxLength={1000}
                            value={form.data.reason}
                            onChange={(event) => {
                                form.clearErrors('reason');
                                form.setData('reason', event.target.value);
                            }}
                            aria-invalid={!!form.errors.reason}
                            aria-describedby="reason-hint"
                            className={inputClass}
                        />
                    </Field>
                    <p
                        id="reason-hint"
                        className="-mt-2 text-[13px] text-quiet"
                    >
                        Required. Sales sees exactly what you write.
                    </p>
                    <DialogButtons
                        confirm="Return to Sales"
                        disabled={form.processing}
                        onConfirm={giveBack}
                        onCancel={() => setAsking(null)}
                    />
                </DialogContent>
            </Dialog>

            <ActionBar>
                <p className="flex items-center justify-between">
                    <span>Total</span>
                    <strong className="text-base font-semibold">
                        {quotation.total}
                    </strong>
                </p>
                <div className="flex gap-2">
                    <StaffButton
                        size="bar"
                        className="flex-1"
                        onClick={() => setAsking('approve')}
                    >
                        Approve {name}
                    </StaffButton>
                    <StaffButton
                        variant="outline"
                        size="bar"
                        className="w-auto"
                        onClick={() => setAsking('return')}
                    >
                        Return
                    </StaffButton>
                </div>
            </ActionBar>
        </>
    );
}

/** "INQ-1025 · R1", or "INQ-1025 · Refund". */
function shortHeading(card: ApprovalCard): string {
    return `${card.reference} · ${card.name ?? 'Refund'}`;
}

/** "Kim Abad" as "KA". */
function initials(name: string): string {
    return name
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word.charAt(0).toUpperCase())
        .join('');
}

/** A change that lowers the price, as "−₱7,920.00". */
function isLower(change: string): boolean {
    return /^[−-]₱/.test(change);
}

/** The revision before beside this one: a table, or a list on a phone. */
function Changes({ quotation }: { quotation: ApprovalDetail }) {
    return (
        <>
            <table className="hidden w-full border-collapse lg:table">
                <thead>
                    <tr className="border-b border-neutral-200">
                        <th scope="col" className={cn(thClass, 'w-[34%] pl-5')}>
                            <span className="sr-only">What changed</span>
                        </th>
                        {[quotation.before, quotation.name, 'Change'].map(
                            (title) => (
                                <th
                                    key={title}
                                    scope="col"
                                    className={cn(
                                        thClass,
                                        'w-[22%] text-right last:pr-5',
                                    )}
                                >
                                    {title}
                                </th>
                            ),
                        )}
                    </tr>
                </thead>
                <tbody className="divide-y divide-neutral-200 text-sm">
                    {quotation.changes.map((row, index) => (
                        <tr
                            key={index}
                            className={cn(
                                row.label === 'Total' && 'font-semibold',
                            )}
                        >
                            <th
                                scope="row"
                                className="py-2.5 pr-3 pl-5 text-left font-[inherit]"
                            >
                                {row.label}
                            </th>
                            <td className="px-3 py-2.5 text-right text-quiet">
                                {row.old}
                            </td>
                            <td className="px-3 py-2.5 text-right font-semibold">
                                {row.new}
                            </td>
                            <td
                                className={cn(
                                    'py-2.5 pr-5 pl-3 text-right',
                                    isLower(row.change) && 'text-green-800',
                                )}
                            >
                                {row.change}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <ul className="divide-y divide-neutral-200 lg:hidden">
                {quotation.changes.map((row, index) => (
                    <li key={index} className="px-4 py-3">
                        <p className="flex justify-between gap-3 font-semibold">
                            <span className="min-w-0">{row.label}</span>
                            <span
                                className={cn(
                                    'shrink-0',
                                    isLower(row.change) && 'text-green-800',
                                )}
                            >
                                {row.change}
                            </span>
                        </p>
                        <p className="mt-0.5 text-sm">
                            <span className="text-quiet">{row.old}</span>{' '}
                            <span aria-hidden={true}>→</span>
                            <span className="sr-only">now</span> {row.new}
                        </p>
                    </li>
                ))}
            </ul>
        </>
    );
}

Approvals.layout = {
    breadcrumbs: [{ title: 'Approvals', href: approvals() }],
};
