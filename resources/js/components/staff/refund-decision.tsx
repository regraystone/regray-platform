import { useForm } from '@inertiajs/react';
import { Clock } from 'lucide-react';
import { useState } from 'react';
import { decisionSide } from '@/components/staff/decision-parts';
import { Details } from '@/components/staff/details';
import { FormDialog, WhatHappens } from '@/components/staff/supply-window';
import {
    ActionBar,
    Badge,
    EmptyRow,
    Field,
    inputClass,
    Panel,
    StaffButton,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { decide } from '@/routes/owner/refunds';
import type { RefundDetail } from '@/types/owner';

/** One refund: why, what the client paid, and the owner's answer. */
export function RefundDecision({ refund }: { refund: RefundDetail }) {
    const [asking, setAsking] = useState<'approve' | 'decline' | null>(null);
    const form = useForm({ decision: '', reason: '' });

    const send = (decision: 'approved' | 'declined') => {
        form.transform((data) => ({ ...data, decision }));
        form.submit(decide(refund.id));
    };
    const close = () => {
        form.reset();
        form.clearErrors();
        setAsking(null);
    };
    const steps = refund.is_zero
        ? [['The inquiry is cancelled', 'There is nothing to pay back.']]
        : [
              [
                  'Accounting pays the refund',
                  'Online payments go back through PayMongo, the rest by bank transfer or check.',
              ],
              ['The inquiry is cancelled', 'Once the refund is paid.'],
          ];
    const approve = refund.is_zero ? 'Approve, no refund' : 'Approve refund';

    return (
        <>
            <div className="flex min-w-0 flex-col gap-6">
                <header>
                    <div className="flex flex-wrap items-center gap-3">
                        <h2 className="text-xl font-semibold tracking-[-0.02em] lg:text-2xl">
                            Refund for {refund.client}
                        </h2>
                        <Badge {...refund.status} />
                    </div>
                    <p className="mt-1">
                        {refund.reference}, {refund.title}. Requested
                        {refund.by && ` by ${refund.by}`}, {refund.requested}.
                    </p>
                </header>

                <Panel
                    title="Why the client wants it"
                    bodyClassName="p-4 lg:p-5"
                >
                    <blockquote className="border-l-[3px] border-neutral-900 pl-4 whitespace-pre-line">
                        {refund.reason}
                    </blockquote>
                </Panel>

                <Panel
                    title="What the client paid"
                    aside={`Quotation ${refund.quotation}, ${refund.quotation_total}`}
                >
                    {refund.payments.length === 0 ? (
                        <EmptyRow>Nothing.</EmptyRow>
                    ) : (
                        <ul className="divide-y divide-neutral-200">
                            {refund.payments.map((payment, index) => (
                                <li
                                    key={index}
                                    className="flex justify-between gap-4 px-4 py-3 lg:px-5"
                                >
                                    <span>
                                        <span className="block font-semibold">
                                            {payment.how}
                                        </span>
                                        <span className="block text-[13px] text-quiet">
                                            {payment.when}
                                        </span>
                                    </span>
                                    <span className="font-semibold">
                                        {payment.amount}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>

            <div
                className={cn(
                    decisionSide,
                    'flex flex-col gap-6 lg:-m-px lg:p-px',
                )}
            >
                <section
                    aria-labelledby="decision"
                    className="flex flex-col gap-4 rounded-md border border-neutral-200 p-4 lg:border-neutral-900 lg:p-6 lg:ring-1 lg:ring-neutral-900"
                >
                    <p className="inline-flex items-center gap-1.5 self-start rounded-md border border-amber-200 bg-amber-50 px-2 py-[3px] text-[11px] leading-[14px] font-bold tracking-[0.05em] text-amber-800 uppercase">
                        <Clock aria-hidden={true} className="size-3" />
                        Waiting {refund.waiting}
                    </p>
                    <div>
                        <h2
                            id="decision"
                            className="font-sans text-sm font-normal"
                        >
                            Refund to approve
                        </h2>
                        <p className="font-display text-[30px] leading-10 font-semibold tracking-[-0.03em]">
                            {refund.total}
                        </p>
                    </div>
                    <Details
                        rows={[
                            ['Client paid', refund.paid],
                            ['We keep for work done', refund.kept],
                        ]}
                    />
                    <StaffButton
                        size="bar"
                        onClick={() => setAsking('approve')}
                        className="max-lg:hidden"
                    >
                        {approve}
                    </StaffButton>
                    <StaffButton
                        variant="danger"
                        size="bar"
                        onClick={() => setAsking('decline')}
                        className="max-lg:hidden"
                    >
                        Decline
                    </StaffButton>
                    {refund.back_to && (
                        <p className="text-[13px] text-quiet">
                            If you decline, the inquiry goes back to{' '}
                            {refund.back_to} and the work continues.
                        </p>
                    )}
                    <p className="text-[13px] text-quiet">
                        Each asks you to confirm in a window first.
                    </p>
                </section>

                <Panel title="If you approve" bodyClassName="p-4 lg:p-5">
                    <ol className="flex flex-col gap-4">
                        {steps.map(([title, text], index) => (
                            <li key={title} className="flex gap-3.5">
                                <span
                                    aria-hidden={true}
                                    className="grid size-7 shrink-0 place-items-center rounded-full border border-neutral-400 text-xs font-bold text-quiet"
                                >
                                    {index + 1}
                                </span>
                                <span>
                                    <span className="block font-semibold">
                                        {title}
                                    </span>
                                    <span className="block text-[13px] text-quiet">
                                        {text}
                                    </span>
                                </span>
                            </li>
                        ))}
                    </ol>
                </Panel>
            </div>

            {asking === 'approve' && (
                <FormDialog
                    onOpenChange={close}
                    className="sm:max-w-[432px]"
                    title={`Approve the refund for ${refund.reference}?`}
                    back="Cancel"
                    confirm={approve}
                    processing={form.processing}
                    onSubmit={() => send('approved')}
                >
                    <p className="text-sm">
                        {refund.is_zero
                            ? `Nothing is paid back to ${refund.client}, and the inquiry is cancelled.`
                            : `Accounting pays ${refund.total} back to ${refund.client}, then the inquiry is cancelled.`}
                    </p>
                    <Details
                        lined
                        rows={[
                            ['Client paid', refund.paid],
                            ['We keep for work done', refund.kept],
                            ['Refund', refund.total],
                        ]}
                    />
                </FormDialog>
            )}
            {asking === 'decline' && (
                <FormDialog
                    onOpenChange={close}
                    title="Decline this refund"
                    description={`${refund.reference}, ${refund.client}, ${refund.total}`}
                    back="Cancel"
                    confirm="Decline refund"
                    danger
                    processing={form.processing}
                    onSubmit={() => send('declined')}
                >
                    <Field
                        id="reason"
                        label="Reason (required)"
                        hint={`${refund.by ?? 'Sales'} sees this and tells the client.`}
                        error={form.errors.reason}
                    >
                        <textarea
                            id="reason"
                            required
                            rows={2}
                            maxLength={1000}
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            aria-invalid={!!form.errors.reason}
                            className={inputClass}
                        />
                    </Field>
                    <WhatHappens
                        items={[
                            refund.back_to
                                ? `The inquiry goes back to ${refund.back_to}, and the work continues.`
                                : 'The work continues.',
                        ]}
                    />
                </FormDialog>
            )}

            <ActionBar>
                <p className="flex items-center justify-between">
                    <span>Refund</span>
                    <strong className="text-base font-semibold">
                        {refund.total}
                    </strong>
                </p>
                <div className="flex gap-2">
                    <StaffButton
                        size="bar"
                        className="flex-1"
                        onClick={() => setAsking('approve')}
                    >
                        {approve}
                    </StaffButton>
                    <StaffButton
                        variant="danger"
                        size="bar"
                        className="w-auto"
                        onClick={() => setAsking('decline')}
                    >
                        Decline
                    </StaffButton>
                </div>
            </ActionBar>
        </>
    );
}
