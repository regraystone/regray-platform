import { Link } from '@inertiajs/react';
import { ClipboardList, FileText, MessageCircleMore } from 'lucide-react';
import type { InquiryTab } from '@/components/staff/inquiry-overview';
import { InquiryPage } from '@/components/staff/inquiry-page';
import { Badge, labelClass, staffButton } from '@/components/staff/ui';
import { inquiries } from '@/routes/operations';
import { show } from '@/routes/operations/inquiries';
import { inbox } from '@/routes/staff';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { StatusBadge } from '@/types/marketing';
import type { JobOrderFile } from '@/types/operations';
import type { InquiryProgress } from '@/types/sales';

type JobOrder = {
    url: string;
    number: string | null;
    state: StatusBadge;
    by: string | null;
    issued: string | null;
    file: JobOrderFile | null;
    note: string | null;
    checked_by: string | null;
};

type Props = {
    tab: InquiryTab;
    inquiry: InquiryDetail;
    progress: InquiryProgress;
    history: HistoryEntry[];
    histories: Record<string, string>;
    job_order: JobOrder;
};

/** An inquiry as the Operations Coordinator reads it. They change it only through the job order. */
export default function OperationsInquiryPage({
    tab,
    inquiry,
    progress,
    history,
    histories,
    job_order,
}: Props) {
    const { reference, group_chat_id } = inquiry;
    const tabHref = (name: InquiryTab) =>
        show(reference, name === 'overview' ? {} : { query: { tab: name } });
    const button = (size: 'base' | 'bar') => (
        <Link
            href={job_order.url}
            className={staffButton({ size, className: 'w-full lg:w-auto' })}
        >
            <ClipboardList aria-hidden={true} className="size-4" />
            {job_order.number ? 'Open job order' : 'Create job order'}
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
            actions={
                <>
                    {openChat()}
                    {button('base')}
                </>
            }
            bar={
                <>
                    {openChat('min-h-12 shrink-0')}
                    {button('bar')}
                </>
            }
            money={<JobOrderBox jobOrder={job_order} />}
        />
    );
}

/** The job order, its file, and the Records Coordinator's note for operations. */
function JobOrderBox({ jobOrder }: { jobOrder: JobOrder }) {
    return (
        <section
            aria-labelledby="job-order"
            className="flex flex-col gap-3 rounded-md border border-neutral-900 p-4 ring-1 ring-neutral-900 lg:p-6"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2
                    id="job-order"
                    className="text-xl font-semibold tracking-[-0.02em]"
                >
                    {jobOrder.number
                        ? `Job order ${jobOrder.number}`
                        : 'Job order'}
                </h2>
                <Badge {...jobOrder.state} />
            </div>
            <p className="text-sm">
                {jobOrder.issued
                    ? `${jobOrder.by} submitted it on ${jobOrder.issued}.`
                    : jobOrder.number
                      ? `${jobOrder.by} started it. It is not submitted yet.`
                      : 'Not started yet.'}
            </p>
            {jobOrder.file && (
                <a
                    href={jobOrder.file.url}
                    target="_blank"
                    rel="noreferrer"
                    className="flex items-center gap-2 text-sm font-semibold underline underline-offset-4"
                >
                    <FileText aria-hidden={true} className="size-4 shrink-0" />
                    <span className="truncate">{jobOrder.file.name}</span>
                </a>
            )}
            <div>
                <p className={labelClass}>
                    Note from {jobOrder.checked_by ?? 'the Records Coordinator'}
                </p>
                <p className="mt-1.5 text-sm whitespace-pre-line">
                    {jobOrder.note ?? 'No note.'}
                </p>
            </div>
        </section>
    );
}
