import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { Details } from '@/components/staff/details';
import { FileLinks } from '@/components/staff/file-links';
import { EmptyBox } from '@/components/staff/inquiry-overview';
import { PaymentCard } from '@/components/staff/payment-card';
import { Badge, Panel, StaffButton } from '@/components/staff/ui';
import { ask, remind } from '@/routes/accounting/payments';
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
                    {money.due.label}, {money.due.amount}. {money.due.note}.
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
            {money.due?.statement && (
                <Panel title="Billing statement" bodyClassName="p-4 lg:p-5">
                    <FileLinks files={[money.due.statement]} />
                </Panel>
            )}
            {money.payments.length === 0 && money.refunds.length === 0 && (
                <EmptyBox>Nothing is paid yet.</EmptyBox>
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

/** Sends the payment request, or a reminder of it. */
export function DueButton({
    reference,
    due,
    size = 'small',
    label,
    className,
}: {
    reference: string;
    due: Due;
    size?: 'base' | 'small' | 'tap';
    /** What the reminder button says. */
    label?: string;
    className?: string;
}) {
    const [sending, setSending] = useState(false);
    const post = (action: { url: string }) =>
        router.post(
            action.url,
            {},
            {
                preserveScroll: true,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
            },
        );

    if (due.can_send) {
        return (
            <StaffButton
                size={size}
                disabled={sending}
                onClick={() => post(ask(reference))}
                className={className}
            >
                Send request
            </StaffButton>
        );
    }

    const { request } = due;

    return request && !due.check ? (
        <StaffButton
            variant={label ? 'solid' : 'outline'}
            size={size}
            disabled={sending || !due.can_remind}
            onClick={() => post(remind(request.id))}
            className={className}
        >
            {due.can_remind ? (label ?? 'Remind') : 'Reminded today'}
        </StaffButton>
    ) : null;
}
