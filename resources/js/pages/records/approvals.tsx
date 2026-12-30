import { Head, setLayoutProps } from '@inertiajs/react';
import { useEffect } from 'react';
import { ClientAnswer, RecordedBefore } from '@/components/staff/client-answer';
import type { Now, Recorded } from '@/components/staff/client-answer';
import {
    decisionGrid,
    NextInLine,
    NextWaiting,
    WaitingCount,
    WaitingQueue,
} from '@/components/staff/decision-parts';
import { EmptyRow, PageHead } from '@/components/staff/ui';
import { approvals } from '@/routes/records';
import type { WaitingItem } from '@/types/marketing';
import type { OpenAnswer } from '@/types/records';

type Props = {
    waiting: WaitingItem[];
    open: OpenAnswer | null;
    recorded: Recorded[];
    now: Now;
};

/** Where a yes given outside the app, by a client with no account, is recorded with its proof. */
export default function Approvals({ waiting, open, recorded, now }: Props) {
    const reference = open?.reference;
    const url = open?.url;

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Record approval', href: approvals() },
                ...(reference && url ? [{ title: reference, href: url }] : []),
            ],
        });
    }, [reference, url]);

    return (
        <>
            <Head title="Record approval" />
            <PageHead
                title="Record approval"
                badge={<WaitingCount count={waiting.length} />}
                action={
                    <NextWaiting
                        items={waiting}
                        url={url}
                        label="Next approval"
                    />
                }
                keepAction
            >
                <span className="max-lg:hidden">
                    For a client who said yes by phone or on paper. You record
                    their decision, and you need proof.
                </span>
            </PageHead>

            {open ? (
                <div className={decisionGrid}>
                    <WaitingQueue items={waiting} url={url} />
                    <ClientAnswer
                        // A new form for each answer.
                        key={open.key}
                        answer={open}
                        now={now}
                        next={
                            <NextInLine
                                items={waiting}
                                url={url}
                                className="max-lg:order-5"
                            />
                        }
                        recorded={<RecordedBefore recorded={recorded} />}
                    />
                </div>
            ) : (
                <div className="flex flex-col gap-6">
                    <div className="rounded-md border border-neutral-200">
                        <EmptyRow>
                            Nothing waits to be recorded. A quotation or site
                            visit of a client with no account appears here while
                            it waits for their answer.
                        </EmptyRow>
                    </div>
                    <RecordedBefore recorded={recorded} />
                </div>
            )}
        </>
    );
}

Approvals.layout = {
    breadcrumbs: [{ title: 'Record approval', href: approvals() }],
};
