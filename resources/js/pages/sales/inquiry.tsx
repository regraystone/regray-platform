import { Link } from '@inertiajs/react';
import { CalendarPlus, MessageCircleMore, Pencil } from 'lucide-react';
import { useState } from 'react';
import type { InquiryTab } from '@/components/staff/inquiry-overview';
import { InquiryPage } from '@/components/staff/inquiry-page';
import { QuoteButton } from '@/components/staff/quote-button';
import { StatusDialog } from '@/components/staff/status-dialog';
import { staffButton, StaffButton } from '@/components/staff/ui';
import { WithdrawButton } from '@/components/staff/withdraw-button';
import { inquiries, visits } from '@/routes/sales';
import { notes, show } from '@/routes/sales/inquiries';
import { inbox } from '@/routes/staff';
import { edit } from '@/routes/staff/inquiries';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { SalesInquiry } from '@/types/sales';

type Props = {
    tab: InquiryTab;
    inquiry: InquiryDetail;
    sales: SalesInquiry;
    can: { edit: boolean; note: boolean };
    history: HistoryEntry[];
    histories: Record<string, string>;
};

/** An inquiry of the sales person, with what they can do next. */
export default function SalesInquiryPage({
    tab,
    inquiry,
    sales,
    can,
    history,
    histories,
}: Props) {
    const { reference } = inquiry;

    return (
        <InquiryPage
            tab={tab}
            inquiry={inquiry}
            progress={{ ...sales, badges: sales.update.badges }}
            history={history}
            histories={histories}
            listHref={inquiries()}
            tabHref={(name) =>
                show(
                    reference,
                    name === 'overview' ? {} : { query: { tab: name } },
                )
            }
            quote={sales.quote}
            addNote={can.note ? notes(reference) : undefined}
            nextActions={<NextActions reference={reference} sales={sales} />}
            actions={
                <>
                    {inquiry.group_chat_id !== null && (
                        <Link
                            href={inbox({
                                query: { chat: inquiry.group_chat_id },
                            })}
                            className={staffButton({ variant: 'outline' })}
                        >
                            <MessageCircleMore
                                aria-hidden={true}
                                className="size-4"
                            />
                            Open chat
                        </Link>
                    )}
                    {can.edit && (
                        <Link
                            href={edit(reference)}
                            className={staffButton({ variant: 'outline' })}
                        >
                            <Pencil aria-hidden={true} className="size-4" />
                            Edit details
                        </Link>
                    )}
                    <StatusButton inquiry={inquiry} sales={sales} />
                </>
            }
            bar={
                <>
                    <StatusButton
                        inquiry={inquiry}
                        sales={sales}
                        className="min-h-12 flex-1"
                    />
                    {can.edit && (
                        <Link
                            href={edit(reference)}
                            aria-label="Edit details"
                            className={staffButton({
                                variant: 'outline',
                                className: 'min-h-12 px-4',
                            })}
                        >
                            <Pencil aria-hidden={true} className="size-4" />
                        </Link>
                    )}
                    {inquiry.group_chat_id !== null && (
                        <Link
                            href={inbox({
                                query: { chat: inquiry.group_chat_id },
                            })}
                            aria-label="Open chat"
                            className={staffButton({
                                variant: 'outline',
                                className: 'min-h-12 px-4',
                            })}
                        >
                            <MessageCircleMore
                                aria-hidden={true}
                                className="size-4"
                            />
                        </Link>
                    )}
                </>
            }
        />
    );
}

/** The buttons for what happens next. */
function NextActions({
    reference,
    sales,
}: {
    reference: string;
    sales: SalesInquiry;
}) {
    const { next, quote, quotations, can_visit } = sales;
    const latest = quotations[0];

    return (
        <>
            {next.visit && (
                <Link
                    href={visits({ query: { site: next.visit.id } })}
                    className={staffButton({
                        variant: next.mine ? 'solid' : 'outline',
                        size: 'tap',
                    })}
                >
                    {next.visit.label}
                </Link>
            )}
            {can_visit && (
                <Link
                    href={visits({ query: { book: reference } })}
                    className={staffButton({
                        variant: 'outline',
                        size: 'tap',
                    })}
                >
                    <CalendarPlus aria-hidden={true} className="size-4" />
                    Book a site visit
                </Link>
            )}
            {!quote.blocked && (
                <QuoteButton
                    reference={reference}
                    quote={quote}
                    variant={next.mine && !next.visit ? 'solid' : 'outline'}
                />
            )}
            {latest?.withdraw && (
                <WithdrawButton
                    reference={reference}
                    revision={latest.revision}
                    note={latest.withdraw}
                />
            )}
        </>
    );
}

function StatusButton({
    inquiry,
    sales,
    className,
}: {
    inquiry: InquiryDetail;
    sales: SalesInquiry;
    className?: string;
}) {
    const [open, setOpen] = useState(false);

    return (
        <StatusDialog
            reference={inquiry.reference}
            client={inquiry.client.name}
            update={sales.update}
            open={open}
            onOpenChange={setOpen}
            trigger={
                <StaffButton className={className}>Update status</StaffButton>
            }
        />
    );
}
