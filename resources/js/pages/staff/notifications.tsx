import { Head, Link, router } from '@inertiajs/react';
import {
    Calendar,
    CheckCheck,
    CircleX,
    Clock,
    FileText,
    MapPin,
    Stamp,
} from 'lucide-react';
import { EmailSwitch } from '@/components/staff/email-switch';
import { ShowMore } from '@/components/staff/show-more';
import {
    EmptyRow,
    PageHead,
    Panel,
    StaffButton,
    TabCount,
    tabClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { open, read } from '@/routes/notifications';
import { notifications } from '@/routes/staff';

type Notice = {
    id: string;
    title: string;
    body: string;
    when: string;
    unread: boolean;
    today: boolean;
    icon: string;
};

type Props = {
    tab: string;
    counts: { all: number; unread: number };
    total: number;
    list: Notice[];
    email: { address: string; on: boolean };
};

const icons: Record<string, typeof Clock> = {
    reminder: Clock,
    stopped: CircleX,
    quotation: Stamp,
    site: MapPin,
    visit: Calendar,
    inquiry: FileText,
};

const tabs: [string, string][] = [
    ['all', 'All'],
    ['unread', 'Unread'],
    ['quotations', 'Quotations'],
    ['visits', 'Visits'],
];

export default function Notifications({
    tab,
    counts,
    total,
    list,
    email,
}: Props) {
    const groups: [string, Notice[]][] = [
        ['Today', list.filter((notice) => notice.today)],
        ['Earlier', list.filter((notice) => !notice.today)],
    ];
    const markAll = () =>
        router.post(read(), {}, { preserveScroll: true, preserveState: true });

    return (
        <>
            <Head title="Notifications" />
            <PageHead
                title="Notifications"
                plain
                action={
                    counts.unread > 0 && (
                        <StaffButton variant="outline" onClick={markAll}>
                            <CheckCheck aria-hidden={true} className="size-4" />
                            Mark all as read
                        </StaffButton>
                    )
                }
            >
                Work handed to you, replies from clients and reminders. A step
                that waits 24 hours sends a reminder.
            </PageHead>
            {counts.unread > 0 && (
                <StaffButton
                    variant="outline"
                    size="tap"
                    onClick={markAll}
                    className="self-start lg:hidden"
                >
                    <CheckCheck aria-hidden={true} className="size-4" />
                    Mark all as read
                </StaffButton>
            )}

            <nav
                aria-label="Kinds of notifications"
                className="-mx-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:mb-6 lg:gap-1 lg:border-b lg:border-neutral-200 lg:px-0"
            >
                {tabs.map(([name, label]) => (
                    <Link
                        key={name}
                        href={notifications({
                            query: name === 'all' ? {} : { tab: name },
                        })}
                        preserveScroll
                        aria-current={tab === name ? 'page' : undefined}
                        className={tabClass(tab === name)}
                    >
                        {label}
                        {(name === 'all' || name === 'unread') && (
                            <TabCount count={counts[name]} />
                        )}
                    </Link>
                ))}
            </nav>

            <div className="flex flex-col gap-6 lg:flex-row lg:items-start">
                <div className="flex min-w-0 flex-1 flex-col gap-6">
                    {list.length === 0 && (
                        <div className="rounded-md border border-neutral-200">
                            <EmptyRow>Nothing here yet.</EmptyRow>
                        </div>
                    )}
                    {groups
                        .filter(([, notices]) => notices.length > 0)
                        .map(([title, notices]) => (
                            <Panel key={title} title={title}>
                                <ul className="divide-y divide-neutral-200">
                                    {notices.map((notice) => (
                                        <NoticeRow
                                            key={notice.id}
                                            notice={notice}
                                        />
                                    ))}
                                </ul>
                            </Panel>
                        ))}
                    <ShowMore shown={list.length} total={total} />
                </div>

                <Panel
                    title="Email copies"
                    className="lg:w-[320px] lg:shrink-0"
                    bodyClassName="p-4 lg:p-5"
                >
                    <EmailSwitch {...email} />
                </Panel>
            </div>
        </>
    );
}

function NoticeRow({ notice }: { notice: Notice }) {
    const Icon = icons[notice.icon] ?? FileText;

    return (
        <li>
            <Link
                href={open(notice.id)}
                className={cn(
                    'flex items-start gap-3.5 px-4 py-4 outline-none hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-inset lg:px-5',
                    notice.unread && 'bg-neutral-50',
                )}
            >
                <span className="grid size-[42px] shrink-0 place-items-center rounded-md border border-neutral-200 bg-white">
                    <Icon aria-hidden={true} className="size-[18px]" />
                </span>
                <span className="min-w-0 flex-1">
                    <span className="block font-semibold break-words">
                        {notice.title}
                    </span>
                    <span className="block text-[13px] break-words text-quiet">
                        {notice.body}
                    </span>
                </span>
                <span className="flex shrink-0 items-center gap-2 text-[13px] text-quiet">
                    {notice.when}
                    {notice.unread && (
                        <span className="size-2.5 rounded-full bg-red-700">
                            <span className="sr-only">Unread</span>
                        </span>
                    )}
                </span>
            </Link>
        </li>
    );
}

Notifications.layout = {
    breadcrumbs: [{ title: 'Notifications', href: notifications() }],
};
