import { Link, router, usePage } from '@inertiajs/react';
import * as Dialog from '@radix-ui/react-dialog';
import { ChevronDown, LogOut, Menu, UserRound, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { menuFor } from '@/components/staff/menu';
import { NotificationBell } from '@/components/staff/notification-bell';
import { Avatar } from '@/components/staff/ui';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useLiveWork } from '@/hooks/use-live-work';
import { useMine } from '@/hooks/use-mine';
import { cn } from '@/lib/utils';
import { dashboard, logout } from '@/routes';
import { show as profile } from '@/routes/profile';
import type { BreadcrumbItem } from '@/types';

function StaffWordmark({ className }: { className?: string }) {
    return (
        <span
            className={cn(
                'flex items-baseline gap-[0.4em] font-display leading-none whitespace-nowrap',
                className,
            )}
        >
            <span className="mr-[-0.12em] font-medium tracking-[0.12em]">
                REGRAY
            </span>
            <span className="font-light">Design Group</span>
        </span>
    );
}

const countOf = (item: { count?: string }, counts?: Record<string, number>) =>
    item.count ? (counts?.[item.count] ?? 0) : 0;

function MenuCount({ count, active }: { count: number; active: boolean }) {
    return count > 0 ? (
        <span
            className={cn(
                'grid min-h-[21px] min-w-[21px] place-items-center rounded-full px-1.5 text-[11px] leading-none font-bold',
                active ? 'bg-white/18' : 'bg-neutral-950/8',
            )}
        >
            {count}
        </span>
    ) : null;
}

const rowClass =
    'flex w-full cursor-pointer items-center gap-3 text-left text-sm uppercase outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-inset';
const activeClass =
    'bg-neutral-900 font-bold text-neutral-50 shadow-[inset_4px_0_0_#fafafa]';

/** The open page, as the menu names it. */
function usePageName(): string {
    const { component, props } = usePage<{ list?: { key: string } }>();

    return component === 'admin/catalog/list'
        ? `${component}/${props.list?.key}`
        : component;
}

/** In a menu with groups, the breadcrumbs start at the group, and name the page as the menu does. */
function useCrumbs(own: BreadcrumbItem[]): BreadcrumbItem[] {
    const page = usePageName();
    const group = menuFor(useMine()).find(
        (item) => item.items && item.pages.includes(page),
    );
    const child = group?.items?.find((item) => item.pages.includes(page));

    if (!group || !child) {
        return own;
    }

    const at = own.findIndex((crumb) => crumb.title === child.title);

    // A page of another role can have its own name for it, which comes first.
    return [group, child, ...own.slice(at < 0 ? 1 : at + 1)];
}

function MenuLinks({ phone = false }: { phone?: boolean }) {
    const mine = useMine();
    const page = usePageName();
    const menu = menuFor(mine);
    const here = menu.find(
        (item) => item.items && item.pages.includes(page),
    )?.title;
    // The group of the open page is open. Opening another closes it, as on a phone there is no room for two.
    const [opened, setOpened] = useState(here);
    const [shownFor, setShownFor] = useState(page);

    if (shownFor !== page) {
        setShownFor(page);
        setOpened(here);
    }

    const size = `${phone ? 'min-h-12' : 'min-h-11'} px-7 py-2.5`;

    return (
        <ul className={cn('flex flex-col', phone ? 'py-4.5' : 'gap-1 py-5')}>
            {menu.map((item) => {
                const active = item.pages.includes(page);

                if (!item.items) {
                    return (
                        <li key={item.title}>
                            <Link
                                href={item.href}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    rowClass,
                                    size,
                                    active
                                        ? activeClass
                                        : 'hover:bg-neutral-100',
                                )}
                            >
                                <item.icon
                                    aria-hidden={true}
                                    className="size-4 shrink-0"
                                />
                                <span className="flex-1">{item.title}</span>
                                <MenuCount
                                    count={countOf(item, mine?.counts)}
                                    active={active}
                                />
                            </Link>
                        </li>
                    );
                }

                const open = opened === item.title;
                const waiting = item.items.reduce(
                    (sum, child) => sum + countOf(child, mine?.counts),
                    0,
                );

                return (
                    <li key={item.title}>
                        <button
                            type="button"
                            aria-expanded={open}
                            onClick={() =>
                                setOpened(open ? undefined : item.title)
                            }
                            className={cn(
                                rowClass,
                                size,
                                'hover:bg-neutral-100',
                                (open || active) && 'font-bold',
                            )}
                        >
                            <item.icon
                                aria-hidden={true}
                                className="size-4 shrink-0"
                            />
                            <span className="flex-1">{item.title}</span>
                            {!open && (
                                <MenuCount count={waiting} active={false} />
                            )}
                            <ChevronDown
                                aria-hidden={true}
                                className={cn(
                                    'size-4 shrink-0',
                                    open && 'rotate-180',
                                )}
                            />
                        </button>
                        {open && (
                            <ul className="bg-neutral-50">
                                {item.items.map((child) => {
                                    const current = child.pages.includes(page);

                                    return (
                                        <li key={child.title}>
                                            <Link
                                                href={child.href}
                                                aria-current={
                                                    current ? 'page' : undefined
                                                }
                                                className={cn(
                                                    rowClass,
                                                    'min-h-11 py-2.5 pr-7 pl-14',
                                                    current
                                                        ? activeClass
                                                        : 'hover:bg-neutral-100',
                                                )}
                                            >
                                                <span className="flex-1">
                                                    {child.title}
                                                </span>
                                                <MenuCount
                                                    count={countOf(
                                                        child,
                                                        mine?.counts,
                                                    )}
                                                    active={current}
                                                />
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}

/** The frame of the staff and client pages: a menu at the side, or behind a button on a phone. */
export default function StaffLayout({
    breadcrumbs = [],
    flush = false,
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    /** For a page that fills the frame itself, such as the inbox. */
    flush?: boolean;
    children: React.ReactNode;
}) {
    const { props, url } = usePage();
    const user = props.auth.user;
    const role = useMine()?.role;
    const crumbs = useCrumbs(breadcrumbs);
    const [menuOpen, setMenuOpen] = useState(false);

    useLiveWork();

    useEffect(() => router.on('navigate', () => setMenuOpen(false)), []);

    return (
        <div className="min-h-screen bg-white text-[15px] leading-normal text-neutral-950 scheme-light lg:grid lg:grid-cols-[256px_minmax(0,1fr)] lg:text-sm/normal">
            <aside className="sticky top-0 hidden h-screen flex-col overflow-y-auto border-r border-neutral-200 lg:flex">
                <div className="flex min-h-16 shrink-0 items-center border-b border-neutral-200 px-6">
                    <Link
                        href={dashboard()}
                        aria-label="Regray Design Group, Home"
                    >
                        <StaffWordmark className="text-base" />
                    </Link>
                </div>
                <nav aria-label="Main menu">
                    <MenuLinks />
                </nav>
            </aside>

            <div className="flex min-w-0 flex-col">
                <header className="sticky top-0 z-10 flex min-h-[60px] items-center justify-between gap-4 border-b border-neutral-200 bg-white py-2 pr-2 pl-4 lg:min-h-16 lg:px-8">
                    <Link
                        href={dashboard()}
                        aria-label="Regray Design Group, Home"
                        className="lg:hidden"
                    >
                        <StaffWordmark className="text-[15px]" />
                    </Link>
                    <nav aria-label="Breadcrumb" className="hidden lg:block">
                        <ol className="flex items-center gap-2 text-sm uppercase">
                            {crumbs.map((crumb, index) =>
                                index === crumbs.length - 1 ? (
                                    <li
                                        key={crumb.title}
                                        aria-current="page"
                                        className="font-bold"
                                    >
                                        {crumb.title}
                                    </li>
                                ) : (
                                    <li
                                        key={crumb.title}
                                        className="flex items-center gap-2"
                                    >
                                        <Link
                                            href={crumb.href}
                                            className="hover:underline hover:underline-offset-4"
                                        >
                                            {crumb.title}
                                        </Link>
                                        <span aria-hidden={true}>/</span>
                                    </li>
                                ),
                            )}
                        </ol>
                    </nav>

                    <div className="flex items-center lg:gap-3">
                        <NotificationBell />
                        <DropdownMenu>
                            <DropdownMenuTrigger className="-mr-1.5 hidden cursor-pointer items-center gap-3 rounded-md px-1.5 py-1 text-left outline-none hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-950 lg:flex">
                                <Avatar name={user.name} />
                                <span>
                                    <span className="block leading-tight font-semibold">
                                        {user.name}
                                    </span>
                                    <span className="block text-xs text-quiet">
                                        {role}
                                    </span>
                                </span>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-52">
                                <DropdownMenuItem asChild>
                                    <Link
                                        href={profile()}
                                        className="w-full cursor-pointer"
                                    >
                                        <UserRound /> Profile
                                    </Link>
                                </DropdownMenuItem>
                                <DropdownMenuItem asChild>
                                    <Link
                                        href={logout()}
                                        as="button"
                                        onClick={() => router.flushAll()}
                                        className="w-full cursor-pointer"
                                    >
                                        <LogOut /> Log out
                                    </Link>
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>

                        <Link
                            href={profile()}
                            aria-label="Profile"
                            className="mx-1 rounded-full outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 max-[374px]:hidden lg:hidden"
                        >
                            <Avatar name={user.name} />
                        </Link>
                        <Dialog.Root open={menuOpen} onOpenChange={setMenuOpen}>
                            <Dialog.Trigger
                                aria-label="Open menu"
                                className="grid size-11 cursor-pointer place-items-center rounded-md outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 lg:hidden"
                            >
                                <Menu aria-hidden={true} className="size-6" />
                            </Dialog.Trigger>
                            <Dialog.Portal>
                                <Dialog.Overlay className="fixed inset-0 z-50 bg-black/60 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0 lg:hidden" />
                                <Dialog.Content className="fixed inset-y-0 left-0 z-50 flex w-full flex-col overflow-y-auto bg-white text-neutral-950 scheme-light outline-none data-[state=closed]:animate-out data-[state=closed]:slide-out-to-left data-[state=open]:animate-in data-[state=open]:slide-in-from-left lg:hidden">
                                    <Dialog.Title className="sr-only">
                                        Main menu
                                    </Dialog.Title>
                                    <Dialog.Description className="sr-only">
                                        The pages of your account.
                                    </Dialog.Description>
                                    <div className="flex min-h-[60px] shrink-0 items-center justify-between border-b border-neutral-200 py-2 pr-2 pl-4">
                                        <StaffWordmark className="text-[15px]" />
                                        <div className="flex items-center gap-1.5">
                                            <Avatar name={user.name} />
                                            <Dialog.Close
                                                aria-label="Close menu"
                                                className="grid size-11 cursor-pointer place-items-center rounded-md outline-none focus-visible:ring-2 focus-visible:ring-neutral-950"
                                            >
                                                <X
                                                    aria-hidden={true}
                                                    className="size-[22px]"
                                                />
                                            </Dialog.Close>
                                        </div>
                                    </div>
                                    <nav
                                        aria-label="Main menu"
                                        className="flex-1"
                                    >
                                        <MenuLinks phone />
                                    </nav>
                                    <div className="border-t border-neutral-200 p-5">
                                        <Link
                                            href={profile()}
                                            className="flex items-center gap-3"
                                        >
                                            <Avatar name={user.name} />
                                            <span className="min-w-0">
                                                <span className="block truncate text-[15px] font-semibold">
                                                    {user.name}
                                                </span>
                                                <span className="block text-[13px] text-quiet">
                                                    {role}
                                                </span>
                                            </span>
                                        </Link>
                                        <Link
                                            href={logout()}
                                            as="button"
                                            onClick={() => router.flushAll()}
                                            className="mt-4 flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-md border border-neutral-300 text-xs font-bold tracking-[0.08em] uppercase"
                                        >
                                            <LogOut
                                                aria-hidden={true}
                                                className="size-4"
                                            />
                                            Log out
                                        </Link>
                                    </div>
                                </Dialog.Content>
                            </Dialog.Portal>
                        </Dialog.Root>
                    </div>
                </header>

                <main
                    key={url.split('?')[0]}
                    className={cn(
                        'min-w-0 flex-1',
                        !flush &&
                            'flex flex-col gap-6 px-4 pt-5 pb-28 lg:block lg:p-8',
                    )}
                >
                    {children}
                </main>
            </div>
        </div>
    );
}
