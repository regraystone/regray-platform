import { Link, router } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useMine } from '@/hooks/use-mine';
import { cn } from '@/lib/utils';
import { open, read } from '@/routes/notifications';
import { notifications } from '@/routes/staff';

export function NotificationBell() {
    const mine = useMine();

    if (!mine) {
        return null;
    }

    const unread = mine.unread_notices;
    const isClient = mine.role === 'Client';

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                aria-label={
                    unread > 0
                        ? `Notifications, ${unread} unread`
                        : 'Notifications'
                }
                className="relative grid size-11 shrink-0 cursor-pointer place-items-center rounded-md outline-none hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-950"
            >
                <Bell aria-hidden={true} className="size-[22px] lg:size-5" />
                {unread > 0 && (
                    <span className="absolute top-[9px] right-2.5 size-[13px] rounded-full border-2 border-white bg-red-700" />
                )}
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                className="w-[min(360px,calc(100vw-32px))] p-0"
            >
                <div className="flex items-center justify-between gap-3 border-b border-neutral-200 px-4 py-3">
                    <p className="font-display text-base font-semibold">
                        Notifications
                    </p>
                    {unread > 0 && (
                        <button
                            type="button"
                            onClick={() =>
                                router.post(
                                    read(),
                                    {},
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                    },
                                )
                            }
                            className="cursor-pointer text-[13px] font-semibold underline underline-offset-4"
                        >
                            Mark all as read
                        </button>
                    )}
                </div>
                <div className="max-h-[min(420px,60vh)] overflow-y-auto">
                    {mine.notices.length === 0 && (
                        <p className="px-4 py-6 text-sm text-quiet">
                            {isClient
                                ? 'Nothing yet. News about your project will show here.'
                                : 'Nothing yet. Work handed to you will show here.'}
                        </p>
                    )}
                    {mine.notices.map((notice) => (
                        <DropdownMenuItem
                            key={notice.id}
                            onSelect={() => router.visit(open(notice.id))}
                            className="flex cursor-pointer items-start gap-3 rounded-none border-b border-neutral-200 px-4 py-3 last:border-b-0"
                        >
                            <span
                                className={cn(
                                    'mt-1.5 size-2 shrink-0 rounded-full',
                                    notice.unread
                                        ? 'bg-red-700'
                                        : 'bg-transparent',
                                )}
                            />
                            <span className="min-w-0 flex-1">
                                <span className="block text-sm font-semibold">
                                    {notice.title}
                                    {notice.unread && (
                                        <span className="sr-only">
                                            , unread
                                        </span>
                                    )}
                                </span>
                                <span className="block text-[13px] text-quiet">
                                    {notice.body}
                                </span>
                                <span className="mt-0.5 block text-xs text-quiet">
                                    {notice.when}
                                </span>
                            </span>
                        </DropdownMenuItem>
                    ))}
                </div>
                {/* The page with all of them is for staff. */}
                {!isClient && mine.notices.length > 0 && (
                    <DropdownMenuItem asChild>
                        <Link
                            href={notifications()}
                            className="flex min-h-11 w-full cursor-pointer items-center justify-center rounded-none border-t border-neutral-200 text-[13px] font-semibold underline underline-offset-4"
                        >
                            See all notifications
                        </Link>
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
