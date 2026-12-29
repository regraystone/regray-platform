import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { useEffect } from 'react';
import {
    decisionGrid,
    NextInLine,
    NextWaiting,
    WaitingCount,
    WaitingQueue,
} from '@/components/staff/decision-parts';
import { OrderDecision } from '@/components/staff/order-decision';
import { EmptyRow, PageHead } from '@/components/staff/ui';
import { checks as checksPage, inquiries } from '@/routes/records';
import { show } from '@/routes/records/checks';
import type { WaitingItem } from '@/types/marketing';
import type { OrderCheck } from '@/types/records';

type Props = {
    waiting: WaitingItem[];
    check: OrderCheck | null;
    record_url: string;
};

/** The paid orders that the Records Coordinator checks before operations starts. */
export default function CheckPage({ waiting, check, record_url }: Props) {
    const reference = check?.reference;
    const url = reference && show(reference).url;

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Order checks', href: checksPage() },
                ...(reference && url ? [{ title: reference, href: url }] : []),
            ],
        });
    }, [reference, url]);

    return (
        <>
            <Head title={reference ? `Check ${reference}` : 'Order checks'} />
            <PageHead
                title="Order checks"
                badge={<WaitingCount count={waiting.length} />}
                action={
                    <NextWaiting items={waiting} url={url} label="Next order" />
                }
                keepAction
            >
                <span className="max-lg:hidden">
                    A paid order appears here once Accounting confirms its
                    initial payment.
                </span>
            </PageHead>

            {check ? (
                <div className={decisionGrid}>
                    <WaitingQueue items={waiting} url={url} />
                    <OrderDecision
                        // A new checklist for each order.
                        key={check.reference}
                        check={check}
                        record_url={record_url}
                    />
                </div>
            ) : (
                <div className="rounded-md border border-neutral-200">
                    <EmptyRow>
                        No orders to check.{' '}
                        <Link href={inquiries()} className="underline">
                            See the inquiries
                        </Link>{' '}
                        you checked before.
                    </EmptyRow>
                </div>
            )}

            <NextInLine items={waiting} url={url} />
        </>
    );
}

CheckPage.layout = {
    breadcrumbs: [{ title: 'Order checks', href: checksPage() }],
};
