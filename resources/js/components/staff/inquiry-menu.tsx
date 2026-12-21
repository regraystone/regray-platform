import { Link } from '@inertiajs/react';
import {
    EllipsisVertical,
    Eye,
    MessageCircleMore,
    Pencil,
    RefreshCw,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { StatusDialog } from '@/components/staff/status-dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { show } from '@/routes/sales/inquiries';
import { inbox } from '@/routes/staff';
import { edit } from '@/routes/staff/inquiries';
import type { InquiryListRow } from '@/types/sales';

const iconButton =
    'grid size-11 cursor-pointer place-items-center rounded-md outline-none hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-950';

/** The eye that opens an inquiry. */
export function ViewInquiry({ reference }: { reference: string }) {
    return (
        <Link
            href={show(reference)}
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
            <DropdownMenu>
                <DropdownMenuTrigger
                    ref={dots}
                    aria-label={`More actions for ${reference}`}
                    className={cn(
                        iconButton,
                        'data-[state=open]:bg-neutral-100',
                    )}
                >
                    <EllipsisVertical aria-hidden={true} className="size-4" />
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="end"
                    className="min-w-44 border-neutral-200 bg-white text-neutral-950 scheme-light [&_[role=menuitem]]:min-h-11 [&_[role=menuitem]]:cursor-pointer [&_[role=menuitem]]:gap-2.5 [&_[role=menuitem]]:px-3 [&_svg]:text-neutral-950"
                >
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
                                <MessageCircleMore aria-hidden={true} /> Open
                                chat
                            </Link>
                        </DropdownMenuItem>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>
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
