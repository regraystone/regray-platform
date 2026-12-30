import { Head, Link, router, setLayoutProps, usePage } from '@inertiajs/react';
import {
    BellOff,
    ChevronLeft,
    Info,
    MessageCircleMore,
    Search,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { ChatDetails } from '@/components/staff/chat-details';
import { ChatPane } from '@/components/staff/chat-pane';
import { ChatSkeleton } from '@/components/staff/chat-skeleton';
import { ClaimButton } from '@/components/staff/claim-button';
import { NewStaffChat } from '@/components/staff/new-staff-chat';
import type { Colleague } from '@/components/staff/new-staff-chat';
import { Avatar, Badge, inputClass, staffButton } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { inbox } from '@/routes/staff';
import type { Chat } from '@/types/chat';
import type { StaffShared } from '@/types/marketing';

type ChatRow = {
    id: number;
    lead_id: number | null;
    name: string;
    /** Whose initials its picture shows. */
    person: string;
    time: string | null;
    preview: string;
    unread: number;
    muted: boolean;
};

type Filter = 'all' | 'unread' | 'unclaimed' | 'claimed' | 'group';

type Props = {
    search: string;
    filter: Filter;
    /** The ones this person's role has. */
    filters: Filter[];
    groups: { unclaimed: ChatRow[]; clients: ChatRow[]; team: ChatRow[] };
    chat: Chat | null;
    /** Null for who may not start a chat. */
    colleagues: Colleague[] | null;
};

/** The search and the filter, as every link of the list keeps them. */
function kept(search: string, filter: Filter) {
    return {
        ...(search ? { q: search } : {}),
        ...(filter === 'all' ? {} : { filter }),
    };
}

/** One chat in the list. */
function ChatLink({
    row,
    search,
    filter,
    active,
    unclaimed = false,
    onOpening,
}: {
    row: ChatRow;
    search: string;
    filter: Filter;
    active: boolean;
    unclaimed?: boolean;
    /** Tells that the chat is being fetched, and when that has ended. */
    onOpening: (row: ChatRow, isOpening: boolean) => void;
}) {
    return (
        <li className="border-b border-neutral-200">
            <Link
                href={inbox({
                    query: { chat: row.id, ...kept(search, filter) },
                })}
                preserveState
                preserveScroll
                onStart={() => onOpening(row, !active)}
                onFinish={() => onOpening(row, false)}
                aria-current={active ? 'true' : undefined}
                className={cn(
                    'flex min-h-[72px] items-center gap-3 px-4 py-3.5 outline-none hover:bg-neutral-50 focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-inset lg:px-5',
                    active && 'bg-neutral-100 hover:bg-neutral-100',
                )}
            >
                <Avatar name={row.person} className="size-10" />
                <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <span className="flex items-baseline justify-between gap-2">
                        <span className="truncate font-bold">{row.name}</span>
                        <span className="text-xs whitespace-nowrap text-quiet">
                            {row.muted && (
                                <BellOff
                                    aria-label="Muted"
                                    className="mr-1 inline size-3"
                                />
                            )}
                            {row.time}
                        </span>
                    </span>
                    <span className="flex items-center justify-between gap-2">
                        <span
                            className={cn(
                                'truncate text-sm lg:text-[13px]',
                                !unclaimed && row.unread === 0 && 'text-quiet',
                            )}
                        >
                            {row.preview}
                        </span>
                        {unclaimed ? (
                            <Badge label="New" tone="amber" />
                        ) : (
                            row.unread > 0 && (
                                <span className="grid min-h-[19px] min-w-5 shrink-0 place-items-center rounded-full bg-neutral-900 px-1.5 text-[11px] font-bold text-neutral-50">
                                    {row.unread}
                                    <span className="sr-only"> unread</span>
                                </span>
                            )
                        )}
                    </span>
                </span>
            </Link>
            {unclaimed && row.lead_id !== null && (
                <div className="px-4 pb-3.5 lg:hidden">
                    <ClaimButton
                        leadId={row.lead_id}
                        name={row.name}
                        size="bar"
                    />
                </div>
            )}
        </li>
    );
}

function Group({
    title,
    aside,
    children,
}: {
    title: string;
    aside?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section>
            <div className="flex min-h-[44px] items-end justify-between px-4 pt-3 pb-2 lg:px-5">
                <h2 className="font-sans text-[13px] font-bold text-quiet">
                    {title}
                </h2>
                {aside && <div className="-my-2 -mr-2">{aside}</div>}
            </div>
            {children}
        </section>
    );
}

export default function Inbox({
    search,
    filter,
    filters,
    groups,
    chat,
    colleagues,
}: Props) {
    const isMarketing =
        (usePage().props.staff as StaffShared | null)?.role === 'Marketing';
    // The Owner and the Administrator read the group chats of everyone.
    const role = (usePage().props.staff as StaffShared | null)?.role;
    const isOwner = role === 'Owner' || role === 'Administrator';
    const [text, setText] = useState(search);
    const [details, setDetails] = useState(false);
    const [opening, setOpening] = useState<ChatRow | null>(null);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    const chatId = chat?.id;

    const reference = chat?.group?.reference;

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Inbox', href: inbox() },
                ...(reference
                    ? [
                          {
                              title: reference,
                              href: inbox({ query: { chat: chatId } }),
                          },
                      ]
                    : []),
            ],
        });
    }, [reference, chatId]);

    useEffect(() => () => clearTimeout(timer.current), []);

    // Coming back to the tab reads the open chat.
    useEffect(() => {
        const onShow = () => {
            if (!document.hidden && chatId !== undefined) {
                router.reload();
            }
        };

        document.addEventListener('visibilitychange', onShow);

        return () => document.removeEventListener('visibilitychange', onShow);
    }, [chatId]);

    const find = (q: string) => {
        setText(q);
        clearTimeout(timer.current);
        timer.current = setTimeout(() => {
            router.get(
                inbox({
                    query: {
                        ...(chatId ? { chat: chatId } : {}),
                        ...kept(q.trim(), filter),
                    },
                }).url,
                {},
                { preserveState: true, preserveScroll: true, replace: true },
            );
        }, 300);
    };

    const list = (rows: ChatRow[], unclaimed = false) => (
        <ul>
            {rows.map((row) => (
                <ChatLink
                    key={row.id}
                    row={row}
                    search={search}
                    filter={filter}
                    active={row.id === chatId}
                    unclaimed={unclaimed}
                    onOpening={(picked, isOpening) =>
                        setOpening((current) =>
                            isOpening
                                ? picked
                                : current?.id === picked.id
                                  ? null
                                  : current,
                        )
                    }
                />
            ))}
        </ul>
    );
    const none =
        groups.unclaimed.length + groups.clients.length + groups.team.length ===
        0;
    const everything = search === '' && filter === 'all';

    return (
        <div className="lg:flex lg:h-[calc(100dvh-64px)]">
            <Head title={chat ? `${chat.name}, Inbox` : 'Inbox'} />
            <div
                className={cn(
                    'pb-10 lg:relative lg:w-[301px] lg:shrink-0 lg:overflow-y-auto lg:border-r lg:border-neutral-200 lg:pb-0',
                    (chat || opening) && 'hidden lg:block',
                )}
            >
                <div className="flex flex-col gap-3.5 px-4 pt-5 pb-3 lg:border-b lg:border-neutral-200 lg:p-5">
                    <h1 className="text-[26px] leading-tight font-bold tracking-[-0.04em] lg:text-2xl">
                        Inbox
                    </h1>
                    <div className="relative">
                        <Search
                            aria-hidden={true}
                            className="absolute top-1/2 left-3 size-4 -translate-y-1/2"
                        />
                        <input
                            type="search"
                            aria-label="Search messages"
                            placeholder="Search messages"
                            value={text}
                            onChange={(event) => find(event.target.value)}
                            className={cn(
                                inputClass,
                                'min-h-12 pl-10 lg:min-h-11',
                            )}
                        />
                    </div>
                    <nav
                        aria-label="Filter chats"
                        className="-mx-4 -my-1 flex gap-2 overflow-x-auto overflow-y-hidden px-4 py-1 lg:-mx-5 lg:px-5"
                    >
                        {filters.map((name) => (
                            <Link
                                key={name}
                                href={inbox({
                                    query: {
                                        ...(chatId ? { chat: chatId } : {}),
                                        ...kept(text.trim(), name),
                                    },
                                })}
                                // A search still waiting would bring the old filter back.
                                onClick={() => clearTimeout(timer.current)}
                                preserveState
                                preserveScroll
                                aria-current={
                                    name === filter ? 'true' : undefined
                                }
                                className={cn(
                                    staffButton({
                                        variant:
                                            name === filter
                                                ? 'solid'
                                                : 'outline',
                                        size: 'tap',
                                    }),
                                    'shrink-0 lg:min-h-9 lg:py-1.5',
                                )}
                            >
                                {name}
                            </Link>
                        ))}
                    </nav>
                </div>

                {none && !everything && (
                    <p className="px-4 py-6 text-quiet lg:px-5">
                        {search === ''
                            ? `No ${filter} chats.`
                            : `No chat matches “${search}”.`}
                    </p>
                )}
                {groups.unclaimed.length > 0 && (
                    <Group title="Unclaimed">
                        {list(groups.unclaimed, true)}
                        <p className="px-4 pt-3 text-[13px] text-quiet lg:hidden">
                            You can read these now and reply after you claim.
                        </p>
                    </Group>
                )}
                {(groups.clients.length > 0 || everything) && (
                    <Group title={isOwner ? 'Group chats' : 'My clients'}>
                        {groups.clients.length === 0 ? (
                            <p className="px-4 pb-4 text-[13px] text-quiet lg:px-5">
                                {isMarketing
                                    ? 'Chats of the leads you own show up here.'
                                    : `The group chats of ${isOwner ? 'every inquiry' : 'your inquiries'} show up here.`}
                            </p>
                        ) : (
                            list(groups.clients)
                        )}
                    </Group>
                )}
                {(groups.team.length > 0 || everything) && (
                    <Group
                        title="Team"
                        aside={
                            colleagues && (
                                <NewStaffChat colleagues={colleagues} />
                            )
                        }
                    >
                        {list(groups.team)}
                    </Group>
                )}
            </div>

            {chat ? (
                <div
                    key={chat.id}
                    className="relative flex h-[calc(100dvh-60px)] min-w-0 flex-1 lg:h-auto"
                >
                    <ChatPane
                        chat={chat}
                        back={
                            <Link
                                href={inbox({
                                    query: kept(search, filter),
                                })}
                                aria-label="Back to the inbox"
                                className="-ml-3 grid size-11 shrink-0 place-items-center lg:hidden"
                            >
                                <ChevronLeft
                                    aria-hidden={true}
                                    className="size-5"
                                />
                            </Link>
                        }
                        aside={
                            chat.type !== 'staff' && (
                                <button
                                    type="button"
                                    aria-expanded={details}
                                    aria-label="Details"
                                    onClick={() => setDetails(!details)}
                                    className="-mr-3 grid size-11 shrink-0 cursor-pointer place-items-center rounded-md lg:hidden"
                                >
                                    <Info
                                        aria-hidden={true}
                                        className="size-5"
                                    />
                                </button>
                            )
                        }
                    />
                    {chat.type !== 'staff' && (
                        <ChatDetails
                            chat={chat}
                            className={cn(
                                'overflow-y-auto bg-white p-5 max-lg:absolute max-lg:inset-x-0 max-lg:top-[73px] max-lg:bottom-0 lg:block lg:w-[260px] lg:shrink-0 lg:border-l lg:border-neutral-200',
                                !details && 'max-lg:hidden',
                            )}
                        />
                    )}
                    {opening && (
                        <ChatSkeleton
                            name={opening.name}
                            className="absolute inset-0 z-10"
                        />
                    )}
                </div>
            ) : opening ? (
                <ChatSkeleton
                    name={opening.name}
                    className="h-[calc(100dvh-60px)] lg:h-auto"
                />
            ) : (
                <div className="hidden flex-1 flex-col items-center justify-center gap-3 text-quiet lg:flex">
                    <MessageCircleMore
                        aria-hidden={true}
                        className="size-8"
                        strokeWidth={1.5}
                    />
                    <p>Pick a chat to read it.</p>
                </div>
            )}
        </div>
    );
}

Inbox.layout = {
    breadcrumbs: [{ title: 'Inbox', href: inbox() }],
    flush: true,
};
