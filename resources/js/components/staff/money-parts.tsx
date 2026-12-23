import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { Details } from '@/components/staff/details';
import { FileLinks } from '@/components/staff/file-links';
import { EmptyBox } from '@/components/staff/inquiry-overview';
import { PaymentCard } from '@/components/staff/payment-card';
import { Badge, Panel, StaffButton } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { remind } from '@/routes/accounting/payments';
import type { Due, Money, RefundRow } from '@/types/payments';

/* The money of an inquiry, on the pages of Sales, the Owner and Accounting. */

/** What the client paid and owes, beside the overview. */
export function MoneyPanel({ money }: { money: Money }) {
    return (
        <Panel
            boxed
            title="Payments"
            aside={money.status && <Badge {...money.status} />}
            bodyClassName="px-5 py-[18px]"
        >
            <MoneyRows money={money} />
            {money.due && (
                <p className="mt-3 text-[13px] text-quiet">
                    Step {money.due.step.position}, {money.due.label},{' '}
                    {money.due.amount}. {money.due.note}.
                </p>
            )}
        </Panel>
    );
}

export function MoneyRows({ money }: { money: Money }) {
    return (
        <Details
            rows={[
                ['Total', money.total],
                ['Received', money.received],
                ['Refunded', money.refunded],
                ['Balance', money.balance],
            ]}
        />
    );
}

/** Every payment and refund. Accounting gives it buttons. */
export function PaymentsTab({
    money,
    today = '',
    readOnly = false,
    children,
}: {
    money: Money | null;
    today?: string;
    readOnly?: boolean;
    /** What comes first, such as the form to record a payment. */
    children?: ReactNode;
}) {
    if (!money) {
        return (
            <EmptyBox>
                No payments yet. They start once the client approves a
                quotation.
            </EmptyBox>
        );
    }

    return (
        <>
            {children}
            <ScheduleTable money={money} />
            {money.payments.length === 0 && money.refunds.length === 0 && (
                <EmptyBox>Nothing is paid yet.</EmptyBox>
            )}
            {money.payments.length > 0 && (
                <h2 className="text-base font-semibold">Payments received</h2>
            )}
            {money.payments.length > 0 && (
                <div className="grid gap-4 lg:grid-cols-2 lg:items-start">
                    {money.payments.map((payment) => (
                        <PaymentCard
                            key={payment.id}
                            payment={payment}
                            today={today}
                            readOnly={readOnly}
                        />
                    ))}
                </div>
            )}
            {money.refunds.map((refund) => (
                <RefundBox key={refund.id} refund={refund} />
            ))}
        </>
    );
}

/** The payment schedule of the quotation in force, and how far each step is. */
function ScheduleTable({ money }: { money: Money }) {
    if (money.steps.length === 0) {
        return null;
    }

    const head = 'text-[11px] font-bold tracking-[.14em] text-quiet uppercase';

    return (
        <Panel
            title="Payment schedule"
            aside={
                <span className="text-[13px] text-quiet">
                    {money.schedule_by}
                </span>
            }
            bodyClassName="overflow-x-auto"
        >
            <table className="w-full min-w-[560px] border-collapse text-sm">
                <thead>
                    <tr className="border-b border-neutral-200">
                        <th
                            scope="col"
                            className={cn(head, 'px-5 py-3 text-left')}
                        >
                            Step
                        </th>
                        <th
                            scope="col"
                            className={cn(head, 'px-3 py-3 text-right')}
                        >
                            Amount
                        </th>
                        <th
                            scope="col"
                            className={cn(head, 'px-3 py-3 text-left')}
                        >
                            Status
                        </th>
                        <th
                            scope="col"
                            className={cn(head, 'py-3 pr-5 pl-3 text-left')}
                        >
                            Billing statement
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {money.steps.map((step) => (
                        <tr
                            key={step.name}
                            className={cn(
                                'border-b border-neutral-200 last:border-b-0',
                                step.is_current && 'bg-amber-50',
                            )}
                        >
                            <td className="px-5 py-3.5">
                                <b className="block">{step.name}</b>
                                <span className="text-[13px] text-quiet">
                                    {step.share}
                                </span>
                            </td>
                            <td className="px-3 py-3.5 text-right font-semibold">
                                {step.amount}
                            </td>
                            <td className="px-3 py-3.5">
                                <Badge {...step.state} />
                                {step.note && (
                                    <span className="mt-1 block text-[13px] text-quiet">
                                        {step.note}
                                    </span>
                                )}
                            </td>
                            <td className="py-3.5 pr-5 pl-3">
                                {step.statement ? (
                                    <>
                                        <a
                                            href={step.statement.url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="underline underline-offset-2"
                                        >
                                            {step.statement.name}
                                        </a>
                                        <span className="block text-[13px] text-quiet">
                                            {step.sent}
                                        </span>
                                    </>
                                ) : (
                                    <span className="text-quiet">—</span>
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </Panel>
    );
}

function RefundBox({ refund }: { refund: RefundRow }) {
    const proofs = refund.parts.flatMap((part) =>
        part.proof ? [part.proof] : [],
    );

    return (
        <Panel
            title={`Refund of ${refund.amount}`}
            aside={<Badge {...refund.state} />}
            bodyClassName="flex flex-col gap-4 p-4 lg:p-5"
        >
            {refund.reason && (
                <p className="rounded-md bg-neutral-100 px-3.5 py-2.5 whitespace-pre-line">
                    {refund.reason}
                </p>
            )}
            <Details
                rows={[
                    ['For', refund.why],
                    ['Requested', refund.requested],
                    ['Decided', refund.decided],
                    ['The owner said', refund.decision_reason],
                    ...refund.parts.map((part): [string, string] => [
                        part.how,
                        [part.amount, part.when, part.number]
                            .filter(Boolean)
                            .join(', '),
                    ]),
                ]}
            />
            {proofs.length > 0 && <FileLinks files={proofs} />}
        </Panel>
    );
}

/** Reminds the client of the open billing statement. */
export function DueButton({
    due,
    size = 'small',
    label,
    className,
}: {
    due: Due;
    size?: 'base' | 'small' | 'tap';
    /** What the button says. */
    label?: string;
    className?: string;
}) {
    const [sending, setSending] = useState(false);
    const { request } = due;

    return request ? (
        <StaffButton
            variant="outline"
            size={size}
            disabled={sending || !due.can_remind}
            onClick={() =>
                router.post(
                    remind(request.id).url,
                    {},
                    {
                        preserveScroll: true,
                        onStart: () => setSending(true),
                        onFinish: () => setSending(false),
                    },
                )
            }
            className={className}
        >
            {due.can_remind ? (label ?? 'Remind') : 'Reminded today'}
        </StaffButton>
    ) : null;
}
