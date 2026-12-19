import { router, useForm } from '@inertiajs/react';
import { FileText, Paperclip, SendHorizontal, X } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { ClaimButton } from '@/components/staff/claim-button';
import { FILE_TYPES, fileProblem } from '@/components/staff/file-picker';
import {
    Avatar,
    Badge,
    FieldError,
    inputClass,
    StaffButton,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { send } from '@/routes/marketing/inbox';
import type { PrivateFile } from '@/types/marketing';

export type ChatMessage = {
    id: number;
    mine: boolean;
    system: boolean;
    sender: string | null;
    body: string | null;
    files: PrivateFile[];
    day: string;
    time: string;
    seen: boolean;
};

export type Chat = {
    id: number;
    type: 'team' | 'inquiry' | 'staff';
    name: string;
    about: string;
    unclaimed: boolean;
    lead_id: number | null;
    can_send: boolean;
    more: boolean;
    messages: ChatMessage[];
    client: {
        id: number;
        name: string;
        account: string;
        phone: string | null;
        email: string;
        inquiries: string[];
        visit: string | null;
    } | null;
    inquiry: string | null;
};

/** One open chat: its name, its messages, and where to reply. */
export function ChatPane({
    chat,
    back,
    aside,
}: {
    chat: Chat;
    back: ReactNode;
    aside: ReactNode;
}) {
    const { messages } = chat;
    const scroller = useRef<HTMLDivElement>(null);
    const drawn = useRef<{ first?: number; last?: number; height: number }>({
        height: 0,
    });
    const first = messages[0]?.id;
    const last = messages.at(-1)?.id;
    const lastIsMine = messages.at(-1)?.mine ?? false;
    const lastSeen = messages.findLast((message) => message.seen)?.id;

    useLayoutEffect(() => {
        const box = scroller.current;

        if (!box) {
            return;
        }

        const before = drawn.current;
        const below = before.height - box.scrollTop - box.clientHeight;

        if (before.first === undefined || lastIsMine || below < 120) {
            // A chat opens at its latest message, and follows new ones.
            if (before.last !== last) {
                box.scrollTop = box.scrollHeight;
            }
        }

        if (before.first !== first && before.last === last) {
            // Earlier messages were added on top: stay at the same message.
            box.scrollTop += box.scrollHeight - before.height;
        }

        drawn.current = { first, last, height: box.scrollHeight };
    }, [first, last, lastIsMine]);

    return (
        <section
            aria-label={`Chat, ${chat.name}`}
            className="flex min-h-0 min-w-0 flex-1 flex-col"
        >
            <header className="flex min-h-[72px] shrink-0 items-center gap-2 border-b border-neutral-200 px-4 py-3 lg:gap-3 lg:px-6">
                {back}
                <div className="min-w-0 flex-1">
                    <h2 className="truncate text-base font-semibold">
                        {chat.name}
                    </h2>
                    <p className="text-[13px]/[1.45] text-quiet">
                        {chat.about}
                    </p>
                </div>
                {chat.unclaimed && <Badge label="Unclaimed" tone="amber" />}
                {aside}
            </header>

            <div
                ref={scroller}
                tabIndex={0}
                role="log"
                aria-label="Messages"
                className="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-4 py-6 outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-inset lg:px-6"
            >
                {chat.more && (
                    <StaffButton
                        variant="outline"
                        size="small"
                        className="shrink-0 self-center"
                        onClick={() =>
                            router.reload({
                                data: { show: messages.length + 50 },
                            })
                        }
                    >
                        Show earlier messages
                    </StaffButton>
                )}
                {messages.length === 0 && (
                    <p className="text-center text-[13px] text-quiet">
                        No messages yet.
                    </p>
                )}
                {messages.map((message, index) => (
                    <div key={message.id} className="contents">
                        {message.day !== messages[index - 1]?.day && (
                            <p className="text-center text-[13px] text-quiet">
                                {message.day}
                            </p>
                        )}
                        <MessageRow
                            message={message}
                            tag={
                                chat.unclaimed && index === 0 && !chat.more
                                    ? 'New client'
                                    : null
                            }
                            seen={message.id === lastSeen}
                        />
                    </div>
                ))}
            </div>

            <footer className="shrink-0 border-t border-neutral-200 bg-white px-4 py-4 lg:px-6">
                {chat.unclaimed && chat.lead_id !== null ? (
                    <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between lg:py-1">
                        <div>
                            <p className="font-semibold">
                                Claim this lead to reply
                            </p>
                            <p className="text-[13px]/[1.4] text-quiet">
                                You become the lead owner, and nobody else can
                                claim it.
                            </p>
                        </div>
                        <ClaimButton leadId={chat.lead_id} name={chat.name} />
                    </div>
                ) : chat.can_send ? (
                    <Composer chatId={chat.id} name={chat.name} />
                ) : (
                    <p className="text-[13px] text-quiet">
                        You can read this chat. Sales replies to the client.
                    </p>
                )}
            </footer>
        </section>
    );
}

function MessageRow({
    message,
    tag,
    seen,
}: {
    message: ChatMessage;
    tag: string | null;
    seen: boolean;
}) {
    if (message.system) {
        return (
            <p className="text-center text-[13px] text-quiet">{message.body}</p>
        );
    }

    const sender = message.sender ?? 'Someone';

    return (
        <div
            className={cn(
                'flex max-w-[88%] gap-2.5 lg:max-w-[76%]',
                message.mine ? 'self-end' : 'self-start',
            )}
        >
            {!message.mine && (
                <Avatar name={sender} className="size-8 text-[11px]" />
            )}
            <div
                className={cn(
                    'flex min-w-0 flex-col gap-1',
                    message.mine ? 'items-end' : 'items-start',
                )}
            >
                <p className="text-[13px]">
                    <strong className={cn(message.mine && 'sr-only')}>
                        {message.mine ? 'You' : sender}
                    </strong>{' '}
                    <span className="text-quiet">
                        {tag ? `${tag}, ${message.time}` : message.time}
                    </span>
                </p>
                {message.body && (
                    <p
                        className={cn(
                            'max-w-full rounded-md px-3.5 py-2.5 text-[15px]/normal break-words whitespace-pre-line',
                            message.mine
                                ? 'bg-neutral-900 text-neutral-50'
                                : 'bg-neutral-100',
                        )}
                    >
                        {message.body}
                    </p>
                )}
                {message.files.map((file) => (
                    <a
                        key={file.id}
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
                                <FileText
                                    aria-hidden={true}
                                    className="size-4 shrink-0"
                                />
                                <span className="truncate font-medium">
                                    {file.name}
                                </span>
                                <span className="shrink-0 text-xs text-quiet">
                                    {file.size}
                                </span>
                            </span>
                        )}
                    </a>
                ))}
                {seen && <p className="text-xs text-quiet">Seen</p>}
            </div>
        </div>
    );
}

function Composer({ chatId, name }: { chatId: number; name: string }) {
    const form = useForm<{ body: string; files: File[] }>({
        body: '',
        files: [],
    });
    const [problem, setProblem] = useState<string | null>(null);
    const { body, files } = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const error =
        problem ??
        errors.body ??
        Object.entries(errors).find(([key]) => key.startsWith('files'))?.[1];

    const submit = () => {
        if (form.processing || (body.trim() === '' && files.length === 0)) {
            return;
        }

        form.submit(send(chatId), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
            className="flex flex-col gap-2"
        >
            {files.length > 0 && (
                <ul className="flex flex-wrap gap-2">
                    {files.map((file, index) => (
                        <li
                            key={`${file.name}-${index}`}
                            className="flex max-w-full items-center gap-1 rounded-md bg-neutral-100 pl-3 text-[13px]"
                        >
                            <span className="truncate">{file.name}</span>
                            <button
                                type="button"
                                aria-label={`Remove ${file.name}`}
                                onClick={() =>
                                    form.setData(
                                        'files',
                                        files.filter((_, at) => at !== index),
                                    )
                                }
                                className="grid size-8 shrink-0 cursor-pointer place-items-center"
                            >
                                <X aria-hidden={true} className="size-3.5" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <div className="flex items-end gap-2">
                <label className="grid size-11 shrink-0 cursor-pointer place-items-center rounded-md border border-neutral-300 focus-within:ring-2 focus-within:ring-neutral-950 hover:bg-neutral-100">
                    <Paperclip aria-hidden={true} className="size-4" />
                    <span className="sr-only">Add files</span>
                    <input
                        type="file"
                        multiple
                        accept={FILE_TYPES}
                        className="sr-only"
                        onChange={(event) => {
                            const next = [
                                ...files,
                                ...Array.from(event.target.files ?? []),
                            ];
                            const wrong = fileProblem(next);
                            setProblem(wrong);

                            if (!wrong) {
                                form.setData('files', next);
                            }

                            event.target.value = '';
                        }}
                    />
                </label>
                <textarea
                    rows={1}
                    maxLength={5000}
                    aria-label={`Message to ${name}`}
                    placeholder="Write a message"
                    value={body}
                    onChange={(event) =>
                        form.setData('body', event.target.value)
                    }
                    onKeyDown={(event) => {
                        if (
                            event.key === 'Enter' &&
                            !event.shiftKey &&
                            !event.nativeEvent.isComposing
                        ) {
                            event.preventDefault();
                            submit();
                        }
                    }}
                    className={cn(
                        inputClass,
                        'field-sizing-content max-h-40 resize-none leading-6',
                    )}
                />
                <StaffButton
                    type="submit"
                    aria-label="Send"
                    disabled={
                        form.processing ||
                        (body.trim() === '' && files.length === 0)
                    }
                    className="px-4"
                >
                    <SendHorizontal aria-hidden={true} className="size-4" />
                    <span className="max-lg:hidden">Send</span>
                </StaffButton>
            </div>
            <FieldError message={error} />
        </form>
    );
}
