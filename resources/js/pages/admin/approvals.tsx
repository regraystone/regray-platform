import { Head, setLayoutProps } from '@inertiajs/react';
import { useEffect } from 'react';
import { BackupButton } from '@/components/staff/backup-dialog';
import type { BackedUpOwner } from '@/components/staff/backup-dialog';
import { ClientAnswer, RecordedBefore } from '@/components/staff/client-answer';
import type { Now, Recorded } from '@/components/staff/client-answer';
import {
    decisionGrid,
    NextInLine,
    NextWaiting,
    WaitingCount,
    WaitingQueue,
} from '@/components/staff/decision-parts';
import { OrderDecision } from '@/components/staff/order-decision';
import { QuotationDecision } from '@/components/staff/quotation-decision';
import { RefundDecision } from '@/components/staff/refund-decision';
import { EmptyRow, PageHead } from '@/components/staff/ui';
import { approvals } from '@/routes/admin';
import type { Option, WaitingItem } from '@/types/marketing';
import type { ApprovalDetail, RefundDetail } from '@/types/owner';
import type { OpenAnswer, OrderCheck } from '@/types/records';

type Props = {
    waiting: WaitingItem[];
    /** The one that is open, under its own type. */
    open:
        | ({ url: string; title: string } & {
              quotation?: ApprovalDetail;
              refund?: RefundDetail;
              check?: OrderCheck;
              answer?: OpenAnswer;
              recorded?: Recorded[];
          })
        | null;
    owners: BackedUpOwner[];
    colleagues: Option[];
    now: Now;
};

/** Everything waiting for someone’s yes, in the owner’s layout. The Administrator can give any of them. */
export default function Approvals({
    waiting,
    open,
    owners,
    colleagues,
    now,
}: Props) {
    const url = open?.url;
    const title = open?.title;
    const next = (
        <NextInLine
            items={waiting}
            url={url}
            className={open?.answer && 'max-lg:order-5'}
        />
    );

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
                        items={waiting}
                        url={url}
                        label="Next approval"
                    >
                        <BackupButton
                            owners={owners}
                            colleagues={colleagues}
                            today={now.date}
                        />
                    </NextWaiting>
                }
                keepAction
                wideText
            >
                Everything waiting for someone’s yes. What you decide is
                recorded under your own name.
            </PageHead>

            {open === null ? (
                <div className="rounded-md border border-neutral-200">
                    <EmptyRow>
                        Nothing waits for a yes. New quotations, refunds, order
                        checks and answers of clients show here.
                    </EmptyRow>
                </div>
            ) : (
                <div className={decisionGrid}>
                    <WaitingQueue items={waiting} url={url} />
                    {open.quotation && (
                        <QuotationDecision
                            // A version Sales sends again starts with an empty reason.
                            key={`${open.quotation.id}-${open.quotation.version}`}
                            quotation={open.quotation}
                        />
                    )}
                    {open.refund && (
                        <RefundDecision key={url} refund={open.refund} />
                    )}
                    {open.check && (
                        <OrderDecision key={url} check={open.check} />
                    )}
                    {open.answer && (
                        <ClientAnswer
                            key={url}
                            answer={open.answer}
                            now={now}
                            next={next}
                            recorded={
                                <RecordedBefore
                                    recorded={open.recorded ?? []}
                                />
                            }
                        />
                    )}
                </div>
            )}

            {!open?.answer && next}
        </>
    );
}

Approvals.layout = {
    breadcrumbs: [{ title: 'Approvals', href: approvals() }],
};
