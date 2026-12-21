import { router } from '@inertiajs/react';
import { Bell, BellOff } from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { ChatComposer } from '@/components/staff/chat-composer';
import type { ComposerTarget } from '@/components/staff/chat-composer';
import { MessageRow } from '@/components/staff/chat-message';
import { MessagesSkeleton } from '@/components/staff/chat-skeleton';
import { ClaimButton } from '@/components/staff/claim-button';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import { Badge } from '@/components/staff/ui';
import { useTyping } from '@/hooks/use-typing';
import { mute } from '@/routes/staff/inbox';
import { destroy } from '@/routes/staff/messages';
import type { Chat, ChatMessage } from '@/types/chat';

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
    const earlier = useRef<HTMLDivElement>(null);
    const drawn = useRef<{ first?: number; last?: number; height: number }>({
        height: 0,
    });
    const [target, setTarget] = useState<ComposerTarget | null>(null);
    const [draft, setDraft] = useState('');
    const [deleting, setDeleting] = useState<ChatMessage | null>(null);
    const { people, tell } = useTyping(chat.id);
    const first = messages[0]?.id;
    const last = messages.at(-1)?.id;
    const count = messages.length;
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
            // The box has no overflow-anchor, or the browser would move it a second time.
            box.scrollTop += box.scrollHeight - before.height;
        }

        drawn.current = { first, last, height: box.scrollHeight };
    }, [first, last, lastIsMine]);

    // Scrolling up to the oldest message fetches the ones before it.
    useEffect(() => {
        const box = scroller.current;
        const top = earlier.current;

        if (!box || !top) {
            return;
        }

        let fetching = false;
        const observer = new IntersectionObserver(
            ([entry]) => {
                if (!entry.isIntersecting || fetching) {
                    return;
                }

                fetching = true;
                router.reload({
                    data: { show: count + 50 },
                    only: ['chat'],
                    onFinish: () => (fetching = false),
                });
            },
            { root: box, rootMargin: '200px 0px 0px' },
        );
        observer.observe(top);

        return () => observer.disconnect();
    }, [first, count, chat.more]);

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
                {chat.muted !== null && (
                    <button
                        type="button"
                        aria-pressed={chat.muted}
                        aria-label="Mute this chat"
                        title={
                            chat.muted
                                ? 'Muted: no emails, and not counted in the menu'
                                : 'Mute this chat'
                        }
                        onClick={() =>
                            router.post(
                                mute(chat.id),
                                { muted: !chat.muted },
                                { preserveScroll: true, preserveState: true },
                            )
                        }
                        className="grid size-11 shrink-0 cursor-pointer place-items-center rounded-md outline-none hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-950"
                    >
                        {chat.muted ? (
                            <BellOff
                                aria-hidden={true}
                                className="size-[18px]"
                            />
                        ) : (
                            <Bell aria-hidden={true} className="size-[18px]" />
                        )}
                    </button>
                )}
                {aside}
            </header>

            <div
                ref={scroller}
                tabIndex={0}
                role="log"
                aria-label="Messages"
                className="relative flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-4 py-6 outline-none [overflow-anchor:none] focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-inset lg:px-6"
            >
                {chat.more && (
                    <div ref={earlier} className="flex shrink-0 flex-col gap-5">
                        <p className="sr-only">Loading earlier messages</p>
                        <MessagesSkeleton />
                    </div>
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
                            showRole={chat.type === 'inquiry'}
                            isLastSeen={message.id === lastSeen}
                            onReply={
                                chat.can_send
                                    ? () =>
                                          setTarget({ mode: 'reply', message })
                                    : null
                            }
                            onEdit={() => setTarget({ mode: 'edit', message })}
                            onDelete={() => setDeleting(message)}
                        />
                    </div>
                ))}
            </div>

            <footer className="relative shrink-0 border-t border-neutral-200 bg-white px-4 py-4 lg:px-6">
                <p
                    role="status"
                    className="absolute inset-x-0 bottom-full truncate bg-white/90 px-4 py-1 text-[13px] text-quiet empty:hidden lg:px-6"
                >
                    {people.length > 0 &&
                        `${people.map((name) => name.split(' ')[0]).join(' and ')} ${people.length === 1 ? 'is' : 'are'} typing…`}
                </p>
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
                    <ChatComposer
                        key={
                            target
                                ? `${target.mode}-${target.message.id}`
                                : 'new'
                        }
                        chatId={chat.id}
                        name={chat.name}
                        target={target}
                        draft={draft}
                        onDraft={setDraft}
                        onTyping={tell}
                        onDone={() => setTarget(null)}
                    />
                ) : (
                    <p className="text-[13px] text-quiet">
                        You can read this chat. Sales replies to the client.
                    </p>
                )}
            </footer>

            <ConfirmDialog
                open={deleting !== null}
                title="Delete this message?"
                description="Everyone in the chat stops seeing it. The system keeps a record."
                confirm="Delete"
                onClose={() => setDeleting(null)}
                onConfirm={() => {
                    if (deleting) {
                        router.delete(destroy(deleting.id), {
                            preserveScroll: true,
                            preserveState: true,
                        });
                    }

                    setDeleting(null);
                }}
            />
        </section>
    );
}
