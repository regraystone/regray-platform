import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { Eye, MessageCircleMore, Pencil, RefreshCw } from 'lucide-react';
import { useRef, useState } from 'react';
import { iconButton, RowMenu } from '@/components/staff/row-actions';
import { StatusDialog } from '@/components/staff/status-dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { inbox } from '@/routes/staff';
import { edit } from '@/routes/staff/inquiries';
import type { InquiryListRow } from '@/types/sales';

/** The eye that opens an inquiry. */
export function ViewInquiry({
    reference,
    href,
}: {
    reference: string;
    href: InertiaLinkProps['href'];
}) {
    return (
        <Link
            href={href}
            aria-label={`View ${reference}`}
            className={iconButton}
        >
            <Eye aria-hidden={true} className="size-4" />
        </Link>
    );
}

/** The three dots of an inquiry in the list: what Sales can do without opening it. */
export function InquiryMenu({ row }: { row: InquiryListRow }) {
    const { reference, client, update, can_edit, chat_id } = row;
    const [isUpdating, setIsUpdating] = useState(false);
    const dots = useRef<HTMLButtonElement>(null);

    return (
        <>
            <RowMenu ref={dots} name={reference}>
                {can_edit && (
                    <DropdownMenuItem asChild>
                        <Link href={edit(reference)}>
                            <Pencil aria-hidden={true} /> Edit details
                        </Link>
                    </DropdownMenuItem>
                )}
                <DropdownMenuItem onSelect={() => setIsUpdating(true)}>
                    <RefreshCw aria-hidden={true} /> Update status
                </DropdownMenuItem>
                {chat_id !== null && (
                    <DropdownMenuItem asChild>
                        <Link href={inbox({ query: { chat: chat_id } })}>
                            <MessageCircleMore aria-hidden={true} /> Open chat
                        </Link>
                    </DropdownMenuItem>
                )}
            </RowMenu>
            <StatusDialog
                reference={reference}
                client={client}
                update={update}
                open={isUpdating}
                onOpenChange={setIsUpdating}
                onCloseAutoFocus={(event) => {
                    // The menu item that opened it is gone, so the dots get the focus back.
                    event.preventDefault();
                    dots.current?.focus();
                }}
            />
        </>
    );
}
