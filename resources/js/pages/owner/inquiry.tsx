import { Link } from '@inertiajs/react';
import { MessageCircleMore } from 'lucide-react';
import type { InquiryTab } from '@/components/staff/inquiry-overview';
import { InquiryPage } from '@/components/staff/inquiry-page';
import { staffButton } from '@/components/staff/ui';
import { inquiries } from '@/routes/owner';
import { show } from '@/routes/owner/inquiries';
import { inbox } from '@/routes/staff';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { Review } from '@/types/owner';
import type { InquiryProgress } from '@/types/sales';

type Props = {
    tab: InquiryTab;
    inquiry: InquiryDetail;
    progress: InquiryProgress & {
        /** The quotation or refund that waits for the Owner. */
        review: Review | null;
    };
    history: HistoryEntry[];
    histories: Record<string, string>;
};

/** An inquiry as the Owner reads it. Only its team changes it. */
export default function OwnerInquiryPage({
    tab,
    inquiry,
    progress,
    history,
    histories,
}: Props) {
    const { reference, group_chat_id } = inquiry;

    const readChat = (className?: string) =>
        group_chat_id !== null && (
            <Link
                href={inbox({ query: { chat: group_chat_id } })}
                className={staffButton({ variant: 'outline', className })}
            >
                <MessageCircleMore aria-hidden={true} className="size-4" />
                Read chat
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
            tabHref={(name) =>
                show(
                    reference,
                    name === 'overview' ? {} : { query: { tab: name } },
                )
            }
            actions={readChat()}
            bar={readChat('min-h-12 flex-1')}
            nextActions={
                progress.review && (
                    <Link
                        href={progress.review.url}
                        className={staffButton({ size: 'tap' })}
                    >
                        {progress.review.button}
                    </Link>
                )
            }
        />
    );
}
