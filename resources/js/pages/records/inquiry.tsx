import { Link } from '@inertiajs/react';
import { ClipboardCheck, MessageCircleMore } from 'lucide-react';
import type { InquiryTab } from '@/components/staff/inquiry-overview';
import { InquiryPage } from '@/components/staff/inquiry-page';
import { MoneyPanel } from '@/components/staff/money-parts';
import { labelClass, staffButton } from '@/components/staff/ui';
import { inquiries } from '@/routes/records';
import { show } from '@/routes/records/inquiries';
import { inbox } from '@/routes/staff';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { InquiryProgress } from '@/types/sales';

type Check = {
    url: string;
    waiting: boolean;
    by: string | null;
    when: string | null;
    note: string | null;
};

type Props = {
    tab: InquiryTab;
    inquiry: InquiryDetail;
    progress: InquiryProgress;
    history: HistoryEntry[];
    histories: Record<string, string>;
    check: Check;
};

/** An inquiry as the Records Coordinator reads it. They change nothing here. */
export default function RecordsInquiryPage({
    tab,
    inquiry,
    progress,
    history,
    histories,
    check,
}: Props) {
    const { reference, group_chat_id } = inquiry;
    const tabHref = (name: InquiryTab) =>
        show(reference, name === 'overview' ? {} : { query: { tab: name } });
    const checkButton = (size: 'base' | 'bar') =>
        check.waiting && (
            <Link
                href={check.url}
                className={staffButton({ size, className: 'w-full lg:w-auto' })}
            >
                <ClipboardCheck aria-hidden={true} className="size-4" />
                Check the order
            </Link>
        );
    const openChat = (className?: string) =>
        group_chat_id !== null && (
            <Link
                href={inbox({ query: { chat: group_chat_id } })}
                className={staffButton({ variant: 'outline', className })}
            >
                <MessageCircleMore aria-hidden={true} className="size-4" />
                Open chat
            </Link>
        );

    return (
        <InquiryPage
            tab={tab}
            inquiry={inquiry}
            progress={progress}
            history={history}
            histories={histories}
            listHref={inquiries()}
            tabHref={tabHref}
            actions={checkButton('base') || openChat()}
            bar={checkButton('bar') || openChat('min-h-12 flex-1')}
            money={
                <div className="flex flex-col gap-4">
                    <CheckBox check={check} />
                    {progress.payments && (
                        <MoneyPanel money={progress.payments} />
                    )}
                </div>
            }
        />
    );
}

/** Whether the order was checked, by whom, and the note for operations. */
function CheckBox({ check }: { check: Check }) {
    return (
        <section
            aria-labelledby="order-check"
            className="flex flex-col gap-3 rounded-md border border-neutral-900 p-4 ring-1 ring-neutral-900 lg:p-6"
        >
            <h2
                id="order-check"
                className="text-xl font-semibold tracking-[-0.02em]"
            >
                Order check
            </h2>
            {check.by ? (
                <>
                    <p className="text-sm">
                        {check.by} approved the order on {check.when}.
                    </p>
                    <div>
                        <p className={labelClass}>Note for operations</p>
                        <p className="mt-1.5 text-sm whitespace-pre-line">
                            {check.note ?? 'No note.'}
                        </p>
                    </div>
                </>
            ) : (
                <p className="text-sm">
                    {check.waiting
                        ? 'The initial payment is in. The order waits for your check.'
                        : 'This order was not checked.'}
                </p>
            )}
        </section>
    );
}
