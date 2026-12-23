import { useState } from 'react';
import type { InquiryTab } from '@/components/staff/inquiry-overview';
import { InquiryPage } from '@/components/staff/inquiry-page';
import { DueButton, PaymentsTab } from '@/components/staff/money-parts';
import { Badge, StaffButton } from '@/components/staff/ui';
import { UpdatePaymentDialog } from '@/components/staff/update-payment-dialog';
import { inquiries } from '@/routes/accounting';
import { show } from '@/routes/accounting/inquiries';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { Option } from '@/types/marketing';
import type { Money } from '@/types/payments';
import type { InquiryProgress } from '@/types/sales';

type Props = {
    tab: InquiryTab;
    inquiry: InquiryDetail;
    progress: InquiryProgress;
    history: HistoryEntry[];
    histories: Record<string, string>;
    methods: Option[];
    today: string;
};

/** An inquiry as Accounting reads it. Only its payments can be changed. */
export default function AccountingInquiryPage({
    tab,
    inquiry,
    progress,
    history,
    histories,
    methods,
    today,
}: Props) {
    const { reference } = inquiry;
    const { payments: money } = progress;
    const tabHref = (name: InquiryTab) =>
        show(reference, name === 'overview' ? {} : { query: { tab: name } });

    return (
        <InquiryPage
            tab={tab}
            inquiry={inquiry}
            progress={progress}
            history={history}
            histories={histories}
            listHref={inquiries()}
            tabHref={tabHref}
            money={
                money && (
                    <PaymentBox
                        reference={reference}
                        client={inquiry.client.name}
                        money={money}
                        methods={methods}
                        today={today}
                    />
                )
            }
            payments={<PaymentsTab money={money} today={today} />}
        />
    );
}

/** Where the payment stands, and the Update payment window. */
function PaymentBox({
    reference,
    client,
    money,
    methods,
    today,
}: {
    reference: string;
    client: string;
    money: Money;
    methods: Option[];
    today: string;
}) {
    const [isOpen, setIsOpen] = useState(false);
    const { due } = money;

    return (
        <section
            aria-labelledby="money"
            className="flex flex-col gap-2 rounded-md border-2 border-neutral-900 p-5"
        >
            <div>
                {money.status && <Badge {...money.status} />}
                <h2
                    id="money"
                    className="mt-2.5 mb-1 font-display text-[22px] font-semibold"
                >
                    Payment
                </h2>
                <p>
                    {due
                        ? due.request
                            ? `Step ${due.step.position}, ${due.step.name}, was billed ${due.billed}.`
                            : `Step ${due.step.position}, ${due.step.name}, is not billed yet.`
                        : 'Nothing is left to bill.'}
                </p>
            </div>
            <dl className="flex flex-col">
                {(
                    [
                        due && [
                            due.request ? 'Billed now' : 'To bill',
                            due.amount,
                        ],
                        due && ['Or everything left', due.everything],
                        ['Received so far', money.received],
                    ].filter(Boolean) as [string, string][]
                ).map(([label, value]) => (
                    <div
                        key={label}
                        className="flex justify-between gap-3 border-b border-dashed border-neutral-200 py-2 last:border-b-0"
                    >
                        <dt className="text-quiet">{label}</dt>
                        <dd className="font-semibold">{value}</dd>
                    </div>
                ))}
            </dl>
            {due && (
                <div className="mt-3.5 flex flex-col gap-2">
                    <UpdatePaymentDialog
                        reference={reference}
                        client={client}
                        status={money.status}
                        due={due}
                        methods={methods}
                        today={today}
                        open={isOpen}
                        onOpenChange={setIsOpen}
                        trigger={<StaffButton>Update payment</StaffButton>}
                    />
                    <DueButton due={due} size="base" label="Remind client" />
                </div>
            )}
            <p className="mt-2.5 text-[13px] text-quiet">
                Online payments through PayMongo update this on their own.
            </p>
        </section>
    );
}
