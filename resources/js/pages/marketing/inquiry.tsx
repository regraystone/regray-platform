import { Link } from '@inertiajs/react';
import { CalendarPlus, MessageCircleMore, Pencil } from 'lucide-react';
import { useRef, useState } from 'react';
import type { MouseEvent } from 'react';
import { ClaimButton } from '@/components/staff/claim-button';
import { asideClass } from '@/components/staff/inquiry-overview';
import type { InquiryTab } from '@/components/staff/inquiry-overview';
import { InquiryPage } from '@/components/staff/inquiry-page';
import { MarkLost } from '@/components/staff/lead-actions';
import {
    AddNoteWindow,
    BookVisitWindow,
    QualifyWindow,
} from '@/components/staff/marketing-windows';
import type { BookingTimes } from '@/components/staff/marketing-windows';
import { staffButton, StaffButton } from '@/components/staff/ui';
import { inquiries } from '@/routes/marketing';
import { show } from '@/routes/marketing/inquiries';
import { inbox } from '@/routes/staff';
import { edit } from '@/routes/staff/inquiries';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { StaffOption } from '@/types/marketing';
import type { InquiryProgress } from '@/types/sales';

type Props = {
    tab: InquiryTab;
    inquiry: InquiryDetail;
    progress: InquiryProgress;
    mine: boolean;
    canEdit: boolean;
    history: HistoryEntry[];
    histories: Record<string, string>;
    salesPeople: StaffOption[];
    draftsmen: StaffOption[];
    booking: BookingTimes;
};

/** Icons only on a phone, where they stay beside the title. */
const headButton = staffButton({
    variant: 'outline',
    className: 'max-lg:w-12 max-lg:px-0',
});

/** An inquiry of a lead Marketing owns, or one nobody claimed yet. */
export default function MarketingInquiryPage({
    tab,
    inquiry,
    progress,
    mine,
    canEdit,
    history,
    histories,
    salesPeople,
    draftsmen,
    booking,
}: Props) {
    const { reference, client, lead, group_chat_id } = inquiry;
    const [opened, setOpened] = useState<
        'qualify' | 'lost' | 'visit' | 'note' | null
    >(null);
    const opener = useRef<HTMLButtonElement>(null);
    const canDecide = mine && inquiry.can_qualify;
    const isUnclaimed = lead.owner === null;
    // The client's own chat, until the inquiry has its group chat.
    const chatId = group_chat_id ?? client.chat_id;

    const opens =
        (name: NonNullable<typeof opened>) =>
        (event: MouseEvent<HTMLButtonElement>) => {
            opener.current = event.currentTarget;
            setOpened(name);
        };

    const windowProps = (name: NonNullable<typeof opened>) => ({
        open: opened === name,
        onCloseAutoFocus: (event: Event) => {
            event.preventDefault();
            opener.current?.focus();
        },
    });

    const close = () => setOpened(null);

    /** In the bar of what happens next, and at the bottom on a phone. */
    const decide = (className?: string) => (
        <>
            {canDecide && (
                <>
                    <StaffButton
                        variant="danger"
                        size="tap"
                        onClick={opens('lost')}
                        className={className}
                    >
                        Mark as lost
                    </StaffButton>
                    <StaffButton
                        size="tap"
                        onClick={opens('qualify')}
                        className={className}
                    >
                        Qualify
                    </StaffButton>
                </>
            )}
            {isUnclaimed && (
                <ClaimButton
                    leadId={lead.id}
                    name={client.name}
                    size="tap"
                    className={className}
                />
            )}
        </>
    );

    return (
        <>
            <InquiryPage
                tab={tab}
                inquiry={inquiry}
                progress={{ ...progress, next: next(inquiry, mine, progress) }}
                history={history}
                histories={histories}
                listHref={inquiries()}
                tabHref={(name) =>
                    show(
                        reference,
                        name === 'overview' ? {} : { query: { tab: name } },
                    )
                }
                keepActions
                actions={
                    mine && (
                        <>
                            {chatId !== null && (
                                <Link
                                    href={inbox({ query: { chat: chatId } })}
                                    className={headButton}
                                >
                                    <MessageCircleMore
                                        aria-hidden={true}
                                        className="size-4"
                                    />
                                    <span className="max-lg:sr-only">
                                        {group_chat_id === null
                                            ? 'Open chat'
                                            : 'Read chat'}
                                    </span>
                                </Link>
                            )}
                            <button
                                type="button"
                                onClick={opens('visit')}
                                className={headButton}
                            >
                                <CalendarPlus
                                    aria-hidden={true}
                                    className="size-4"
                                />
                                <span className="max-lg:sr-only">
                                    Book a visit
                                </span>
                            </button>
                            {canEdit && (
                                <Link
                                    href={edit(reference)}
                                    className={headButton}
                                >
                                    <Pencil
                                        aria-hidden={true}
                                        className="size-4"
                                    />
                                    <span className="max-lg:sr-only">
                                        Edit details
                                    </span>
                                </Link>
                            )}
                        </>
                    )
                }
                nextActions={
                    <div className="contents max-lg:hidden">{decide()}</div>
                }
                bar={
                    (canDecide || isUnclaimed) && (
                        <div className="flex flex-1 flex-row-reverse gap-2">
                            {decide('min-h-12 flex-1')}
                        </div>
                    )
                }
                noteAction={
                    mine && (
                        <button
                            type="button"
                            onClick={opens('note')}
                            className={`${asideClass} cursor-pointer`}
                        >
                            Add note
                        </button>
                    )
                }
            />

            {canDecide && (
                <>
                    <QualifyWindow
                        inquiry={inquiry}
                        salesPeople={salesPeople}
                        draftsmen={draftsmen}
                        onClose={close}
                        {...windowProps('qualify')}
                    />
                    <MarkLost
                        reference={reference}
                        onOpenChange={(open) => !open && close()}
                        {...windowProps('lost')}
                    />
                </>
            )}
            {mine && (
                <>
                    <BookVisitWindow
                        inquiry={inquiry}
                        booking={booking}
                        onClose={close}
                        {...windowProps('visit')}
                    />
                    <AddNoteWindow
                        inquiry={inquiry}
                        onClose={close}
                        {...windowProps('note')}
                    />
                </>
            )}
        </>
    );
}

/** What Marketing does next. After that it is what every role reads. */
function next(
    inquiry: InquiryDetail,
    mine: boolean,
    progress: InquiryProgress,
): InquiryProgress['next'] {
    if (inquiry.lead.owner === null) {
        return {
            ...progress.next,
            title: 'Nobody has claimed this lead.',
            text: 'Claim it to become its owner. After that, only you can qualify it.',
        };
    }

    if (mine && inquiry.can_qualify) {
        return {
            ...progress.next,
            title: 'Qualify it or mark it as lost.',
            text: 'Qualifying gives it a sales person and a draftsman.',
        };
    }

    return inquiry.lost_reason
        ? {
              ...progress.next,
              title: 'Marked as lost.',
              text: inquiry.lost_reason,
          }
        : progress.next;
}
