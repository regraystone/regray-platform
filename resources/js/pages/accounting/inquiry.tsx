import { setLayoutProps } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { InquiryView } from '@/components/staff/inquiry-view';
import type { InquiryProps, InquiryTab } from '@/components/staff/inquiry-view';
import {
    DueButton,
    MoneyRows,
    PaymentsTab,
} from '@/components/staff/money-parts';
import { RecordPayment } from '@/components/staff/record-payment';
import { Badge, Panel, StaffButton } from '@/components/staff/ui';
import { inquiries } from '@/routes/accounting';
import { show } from '@/routes/accounting/inquiries';
import type { Option } from '@/types/marketing';
import type { Money } from '@/types/payments';

type Props = InquiryProps & { methods: Option[]; today: string };

/** An inquiry as Accounting reads it. Only its payments can be changed. */
export default function InquiryPage({ methods, today, ...props }: Props) {
    const { reference, team } = props.inquiry;
    const { payments: money } = props.progress;
    const [tab, setTab] = useState<InquiryTab>('overview');
    const canRecord = !!(money?.due?.request || money?.due?.check);

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Inquiries', href: inquiries() },
                { title: reference, href: show(reference) },
            ],
        });
    }, [reference]);

    return (
        <InquiryView
            {...props}
            list={inquiries()}
            tab={tab}
            onTab={setTab}
            money={
                money && (
                    <MoneyBox
                        reference={reference}
                        money={money}
                        sales={
                            team.find((person) => person.role === 'Sales')
                                ?.name ?? null
                        }
                        onRecord={canRecord ? () => setTab('payments') : null}
                    />
                )
            }
            payments={
                <PaymentsTab money={money} today={today}>
                    {money?.due && canRecord && (
                        <Panel
                            title={
                                money.due.check
                                    ? 'Confirm the check'
                                    : 'Record payment'
                            }
                            aside={`${money.due.label}, ${money.due.amount}`}
                            bodyClassName="p-4 lg:p-5"
                        >
                            <RecordPayment
                                due={money.due}
                                methods={methods}
                                today={today}
                            />
                        </Panel>
                    )}
                </PaymentsTab>
            }
        />
    );
}

/** What is owed, and the next thing to do about it. */
function MoneyBox({
    reference,
    money,
    sales,
    onRecord,
}: {
    reference: string;
    money: Money;
    sales: string | null;
    onRecord: (() => void) | null;
}) {
    const { due } = money;

    return (
        <section
            aria-labelledby="money"
            className="flex flex-col gap-4 rounded-md border border-neutral-900 p-4 ring-1 ring-neutral-900 lg:p-6"
        >
            <div>
                {money.status && <Badge {...money.status} />}
                <h2
                    id="money"
                    className="mt-2 text-xl font-semibold tracking-[-0.02em]"
                >
                    {due ? `${due.label}, ${due.amount}` : 'Payments'}
                </h2>
                {due && (
                    <p
                        className={
                            due.is_late
                                ? 'text-[13px] font-semibold text-rose-700'
                                : 'text-[13px] text-quiet'
                        }
                    >
                        {due.note}
                    </p>
                )}
            </div>
            <MoneyRows money={money} />
            {due && (
                <DueButton
                    reference={reference}
                    due={due}
                    size="base"
                    label="Send a reminder"
                />
            )}
            {onRecord && (
                <StaffButton variant="outline" onClick={onRecord}>
                    {due?.check ? 'Confirm the check' : 'Record payment'}
                </StaffButton>
            )}
            {due?.can_remind && (
                <p className="text-[13px] text-quiet">
                    {due.label === 'Balance' && sales
                        ? `The client and ${sales} get the reminder.`
                        : 'The client gets the reminder.'}
                </p>
            )}
        </section>
    );
}

InquiryPage.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiries() }],
};
