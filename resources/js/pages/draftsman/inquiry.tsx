import { Link } from '@inertiajs/react';
import { MessageCircleMore } from 'lucide-react';
import { VisitDetails } from '@/components/staff/draftsman-visit';
import type { InquiryTab } from '@/components/staff/inquiry-overview';
import { InquiryPage } from '@/components/staff/inquiry-page';
import { labelClass, staffButton } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { inquiries } from '@/routes/draftsman';
import { show } from '@/routes/draftsman/inquiries';
import type { DraftsmanStep, DraftsmanVisit } from '@/types/draftsman';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { InquiryProgress } from '@/types/sales';

type Props = {
    tab: InquiryTab;
    inquiry: InquiryDetail;
    progress: InquiryProgress;
    history: HistoryEntry[];
    histories: Record<string, string>;
    draftsman: {
        chat_url: string | null;
        next: DraftsmanStep;
        where: string;
        sales: string | null;
        visit: DraftsmanVisit | null;
    };
};

/** An inquiry as its draftsman reads it. They answer questions in its group chat. */
export default function DraftsmanInquiryPage({
    tab,
    inquiry,
    progress,
    history,
    histories,
    draftsman,
}: Props) {
    const { reference } = inquiry;
    const tabHref = (name: InquiryTab) =>
        show(reference, name === 'overview' ? {} : { query: { tab: name } });
    const chat = (size: 'base' | 'bar') =>
        draftsman.chat_url && (
            <Link
                href={draftsman.chat_url}
                className={staffButton({ size, className: 'w-full lg:w-auto' })}
            >
                <MessageCircleMore aria-hidden={true} className="size-4" />
                Open group chat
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
            actions={chat('base')}
            bar={chat('bar')}
            money={
                <section
                    aria-labelledby="your-part"
                    className="flex flex-col gap-4 rounded-md border border-neutral-900 p-4 ring-1 ring-neutral-900 lg:p-6"
                >
                    <h2
                        id="your-part"
                        className="text-xl font-semibold tracking-[-0.02em]"
                    >
                        Your part
                    </h2>
                    <div>
                        <p className={labelClass}>Next step</p>
                        <p
                            className={cn(
                                'mt-1 text-sm',
                                draftsman.next.mine && 'font-semibold',
                            )}
                        >
                            {draftsman.next.text}
                        </p>
                    </div>
                    <div>
                        <p className={labelClass}>Where it is</p>
                        <p className="mt-1 text-sm">{draftsman.where}</p>
                        {draftsman.sales && (
                            <p className="text-[13px] text-quiet">
                                With {draftsman.sales}, Sales
                            </p>
                        )}
                    </div>
                    {draftsman.visit && (
                        <div>
                            <p className={cn(labelClass, 'mb-2')}>Site visit</p>
                            <VisitDetails
                                visit={draftsman.visit}
                                showInquiry={false}
                            />
                        </div>
                    )}
                    <p className="text-[13px] text-quiet">
                        Anything you want to show the client, such as a drawing,
                        goes in the group chat. The quotation has no drawings.
                    </p>
                </section>
            }
        />
    );
}
