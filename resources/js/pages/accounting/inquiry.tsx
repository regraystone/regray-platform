import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { InquiryTab } from '@/components/staff/inquiry-overview';
import { InquiryPage } from '@/components/staff/inquiry-page';
import {
    DueButton,
    MoneyRows,
    PaymentsTab,
} from '@/components/staff/money-parts';
import { RecordPayment } from '@/components/staff/record-payment';
import { Badge, Panel, staffButton } from '@/components/staff/ui';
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
    const { reference, team } = inquiry;
    const { payments: money } = progress;
    const canRecord = !!(money?.due?.request || money?.due?.check);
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
                    <MoneyBox
                        reference={reference}
                        money={money}
                        sales={
                            team.find((person) => person.role === 'Sales')
                                ?.name ?? null
                        }
                        recordHref={canRecord ? tabHref('payments') : null}
                    />
                )
            }
            payments={
                <PaymentsTab money={money} today={today}>
                    {money?.due && canRecord && (
                        <Panel
                            boxed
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
    recordHref,
}: {
    reference: string;
    money: Money;
    sales: string | null;
    /** The payments tab, where the form is. */
    recordHref: InertiaLinkProps['href'] | null;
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
            {recordHref && (
                <Link
                    href={recordHref}
                    preserveScroll
                    className={staffButton({ variant: 'outline' })}
                >
                    {due?.check ? 'Confirm the check' : 'Record payment'}
                </Link>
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
