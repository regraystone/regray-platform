import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import {
    decisionGrid,
    NextInLine,
    NextWaiting,
    WaitingCount,
    WaitingQueue,
} from '@/components/staff/decision-parts';
import { QuotationDecision } from '@/components/staff/quotation-decision';
import { RefundDecision } from '@/components/staff/refund-decision';
import { EmptyRow, PageHead } from '@/components/staff/ui';
import { approvals } from '@/routes/owner';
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
                        <QuotationDecision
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

/** "INQ-1025 · R1", or "INQ-1025 · Refund". */
function shortHeading(card: ApprovalCard): string {
    return `${card.reference} · ${card.name ?? 'Refund'}`;
}

Approvals.layout = {
    breadcrumbs: [{ title: 'Approvals', href: approvals() }],
};
