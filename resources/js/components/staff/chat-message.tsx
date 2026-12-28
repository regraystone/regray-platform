import {
    CalendarDays,
    Download,
    Ellipsis,
    FileText,
    PenLine,
    Reply,
    Trash2,
    Wallet,
} from 'lucide-react';
import { Avatar, Badge, staffButton } from '@/components/staff/ui';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import type { ChatCard, ChatMessage } from '@/types/chat';
import type { PrivateFile } from '@/types/marketing';

/** One message of a chat, with what can be done to it. */
export function MessageRow({
    message,
    tag,
    showRole,
    isLastSeen,
    onReply,
    onEdit,
    onDelete,
}: {
    message: ChatMessage;
    tag: string | null;
    /** In a group chat, beside each name. */
    showRole: boolean;
    isLastSeen: boolean;
    onReply: (() => void) | null;
    onEdit: () => void;
    onDelete: () => void;
}) {
    if (message.card) {
        return <Card card={message.card} label={message.body ?? ''} />;
    }

    if (message.system || message.sender === null) {
        return (
            <p className="text-center text-[13px] text-quiet">{message.body}</p>
        );
    }

    const { sender, mine } = message;

    return (
        <div
            className={cn(
                'group flex max-w-[88%] gap-2.5 lg:max-w-[76%]',
                mine ? 'self-end' : 'self-start',
            )}
        >
            {!mine && <Avatar name={sender} className="size-8 text-[11px]" />}
            <div
                className={cn(
                    'flex min-w-0 flex-col gap-1',
                    mine ? 'items-end' : 'items-start',
                )}
            >
                <p className="text-[13px]">
                    <strong className={cn(mine && 'sr-only')}>
                        {mine ? 'You' : sender}
                    </strong>{' '}
                    {showRole && !mine && (
                        <span className="text-quiet">{message.role}, </span>
                    )}
                    <span className="text-quiet">
                        {tag ? `${tag}, ${message.time}` : message.time}
                        {message.edited && ', edited'}
                    </span>
                </p>
                {message.reply_to && (
                    <p className="max-w-full truncate border-l-2 border-neutral-400 pl-2 text-[13px] text-quiet">
                        {message.reply_to.sender && (
                            <strong className="font-semibold">
                                {message.reply_to.sender}:{' '}
                            </strong>
                        )}
                        {message.reply_to.body}
                    </p>
                )}
                <div
                    className={cn(
                        'flex max-w-full items-center gap-1',
                        mine && 'flex-row-reverse',
                    )}
                >
                    <div
                        className={cn(
                            'flex min-w-0 flex-col gap-1',
                            mine ? 'items-end' : 'items-start',
                        )}
                    >
                        {message.body && (
                            <p
                                className={cn(
                                    'max-w-full rounded-md px-3.5 py-2.5 text-[15px]/normal break-words whitespace-pre-line',
                                    mine
                                        ? 'bg-neutral-900 text-neutral-50'
                                        : 'bg-neutral-100',
                                )}
                            >
                                {message.body}
                            </p>
                        )}
                        {message.files.map((file) => (
                            <FileMessage key={file.id} file={file} />
                        ))}
                    </div>
                    {onReply && (
                        <DropdownMenu>
                            <DropdownMenuTrigger
                                aria-label="Message options"
                                className="grid size-9 shrink-0 cursor-pointer place-items-center rounded-md text-quiet outline-none group-hover:opacity-100 hover:bg-neutral-100 focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-neutral-950 data-[state=open]:opacity-100 max-lg:size-11 lg:opacity-0"
                            >
                                <Ellipsis
                                    aria-hidden={true}
                                    className="size-4"
                                />
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align={mine ? 'end' : 'start'}
                                className="[&_[role=menuitem]]:min-h-10 [&_[role=menuitem]]:cursor-pointer"
                            >
                                <DropdownMenuItem onSelect={onReply}>
                                    <Reply /> Reply
                                </DropdownMenuItem>
                                {message.can_change && message.body && (
                                    <DropdownMenuItem onSelect={onEdit}>
                                        <PenLine /> Edit
                                    </DropdownMenuItem>
                                )}
                                {message.can_change && (
                                    <DropdownMenuItem onSelect={onDelete}>
                                        <Trash2 /> Delete
                                    </DropdownMenuItem>
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                </div>
                {isLastSeen && (
                    <p className="text-xs text-quiet">
                        {message.read_by
                            ? `Read by ${message.read_by}`
                            : 'Seen'}
                    </p>
                )}
            </div>
        </div>
    );
}

function FileMessage({ file }: { file: PrivateFile }) {
    return (
        <a
            href={file.url}
            target="_blank"
            rel="noopener noreferrer"
            className="block max-w-full rounded-md border border-neutral-200 outline-none hover:border-neutral-950 focus-visible:ring-2 focus-visible:ring-neutral-950"
        >
            {file.is_image ? (
                <img
                    src={file.url}
                    alt={file.name}
                    className="h-44 max-w-full rounded-md object-cover"
                />
            ) : (
                <span className="flex min-h-11 items-center gap-2 px-3 text-sm">
                    <FileText aria-hidden={true} className="size-4 shrink-0" />
                    <span className="truncate font-medium">{file.name}</span>
                    <span className="shrink-0 text-xs text-quiet">
                        {file.size}
                    </span>
                </span>
            )}
        </a>
    );
}

/** A quotation, a site visit or a schedule the system posted. It always shows how it stands now. */
const cardIcons = {
    quotation: FileText,
    visit: CalendarDays,
    schedule: CalendarDays,
    payment: Wallet,
};

function Card({ card, label }: { card: ChatCard; label: string }) {
    const Icon = cardIcons[card.kind];

    return (
        <section
            aria-label={label}
            className="flex w-full max-w-[640px] flex-col gap-2 self-center"
        >
            <h3 className="text-center font-sans text-[11px] font-bold tracking-[0.08em] uppercase">
                {label}
            </h3>
            <div className="flex overflow-hidden rounded-md border border-neutral-200 bg-neutral-100">
                <div className="grid w-24 shrink-0 place-items-center bg-neutral-200 lg:w-40">
                    <span className="flex flex-col items-center gap-1.5 text-[11px] font-bold uppercase">
                        <Icon aria-hidden={true} className="size-9" />
                        {card.kind === 'quotation' && 'PDF'}
                    </span>
                </div>
                <div className="flex min-w-0 flex-col items-start gap-2 p-4">
                    <div className="min-w-0">
                        <p className="font-semibold">{card.title}</p>
                        <p className="text-[13px] text-quiet">{card.text}</p>
                    </div>
                    <div className="flex flex-wrap gap-1.5">
                        {card.badges.map((badge) => (
                            <Badge key={badge.label} {...badge} />
                        ))}
                    </div>
                    {card.file && (
                        <div className="flex flex-wrap gap-2">
                            <a
                                href={card.file.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className={staffButton({
                                    variant: 'outline',
                                    size: 'small',
                                    className: 'max-lg:min-h-11',
                                })}
                            >
                                {card.kind === 'payment'
                                    ? 'View file'
                                    : 'View PDF'}
                            </a>
                            <a
                                href={card.file.url}
                                download={card.file.name}
                                className={staffButton({
                                    variant: 'outline',
                                    size: 'small',
                                    className: 'max-lg:min-h-11',
                                })}
                            >
                                <Download
                                    aria-hidden={true}
                                    className="size-4"
                                />
                                Download
                            </a>
                        </div>
                    )}
                </div>
            </div>
        </section>
    );
}
