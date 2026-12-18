import { Link, router, usePage } from '@inertiajs/react';
import { ChevronDown, ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useState } from 'react';
import { discoverLinks, primaryLinks } from '@/components/public/site-links';
import { Wordmark } from '@/components/public/wordmark';
import { cn } from '@/lib/utils';
import { dashboard, home, login, register } from '@/routes';

const navLink =
    '-mb-px flex h-full items-center border-b text-[0.9375rem] font-medium tracking-[0.04em] uppercase transition-colors duration-200 hover:border-foreground';

/**
 * The website's header: the wordmark, the main sections with the Discover
 * menu, and Login and Sign up. Below 1180px they move into a full-screen menu.
 */
export function SiteHeader() {
    const { auth } = usePage().props;
    const [discoverOpen, setDiscoverOpen] = useState(false);
    const [menuOpen, setMenuOpen] = useState(false);
    const [menuSectionOpen, setMenuSectionOpen] = useState(false);

    const closeAll = () => {
        setDiscoverOpen(false);
        setMenuOpen(false);
        setMenuSectionOpen(false);
    };

    // Any visit closes the menus, and Escape does too.
    useEffect(() => router.on('navigate', closeAll), []);

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                closeAll();
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, []);

    // The page behind the phone menu does not scroll.
    useEffect(() => {
        document.documentElement.style.overflow = menuOpen ? 'hidden' : '';

        return () => {
            document.documentElement.style.overflow = '';
        };
    }, [menuOpen]);

    const toggleMenu = () => {
        setMenuOpen((open) => !open);
        setMenuSectionOpen(false);
    };

    return (
        <>
            <header
                className="sticky top-0 z-50 bg-background"
                onMouseLeave={() => setDiscoverOpen(false)}
            >
                <div
                    className={cn(
                        'relative z-20 flex h-20 items-center justify-between gap-6 border-b bg-background px-4 transition-colors duration-300 sm:px-8',
                        discoverOpen ? 'border-border' : 'border-transparent',
                    )}
                >
                    <div>
                        <Link
                            href={home()}
                            className="relative flex items-center gap-2 text-[0.9375rem] min-[360px]:text-[1.0625rem] sm:text-xl"
                            aria-label="Regray Design Group home"
                        >
                            <Wordmark />
                        </Link>
                    </div>

                    <nav
                        aria-label="Primary"
                        className="hidden self-stretch min-[1180px]:flex min-[1180px]:gap-[clamp(1.25rem,2.4vw,2.5rem)]"
                    >
                        <Link
                            href={primaryLinks[0].href}
                            className={cn(navLink, 'border-transparent')}
                        >
                            {primaryLinks[0].label}
                        </Link>
                        <button
                            type="button"
                            aria-expanded={discoverOpen}
                            aria-controls="public-menu-panel"
                            className={cn(
                                navLink,
                                'cursor-pointer gap-2',
                                discoverOpen
                                    ? 'border-foreground'
                                    : 'border-transparent',
                            )}
                            onClick={() => setDiscoverOpen((open) => !open)}
                            onMouseEnter={() => setDiscoverOpen(true)}
                        >
                            Discover
                            <ChevronDown
                                strokeWidth={1.5}
                                aria-hidden={true}
                                className={cn(
                                    'size-3.5 shrink-0 transition-transform duration-300 motion-reduce:transition-none',
                                    discoverOpen && 'rotate-180',
                                )}
                            />
                        </button>
                        {primaryLinks.slice(1).map((link) => (
                            <Link
                                key={link.label}
                                href={link.href}
                                className={cn(navLink, 'border-transparent')}
                            >
                                {link.label}
                            </Link>
                        ))}
                    </nav>

                    <div className="hidden items-center gap-5 text-[0.9375rem] font-medium min-[1180px]:flex">
                        {auth.user ? (
                            <Link
                                href={dashboard()}
                                className="rounded-md bg-foreground px-5 py-3 font-semibold text-background transition-colors hover:bg-foreground/80"
                            >
                                My account
                            </Link>
                        ) : (
                            <>
                                <Link
                                    href={login()}
                                    className="border-b border-transparent py-1.5 transition-colors hover:border-foreground"
                                >
                                    Login
                                </Link>
                                <Link
                                    href={register()}
                                    className="rounded-md bg-foreground px-5 py-3 font-semibold text-background transition-colors hover:bg-foreground/80"
                                >
                                    Sign up
                                </Link>
                            </>
                        )}
                    </div>

                    <button
                        type="button"
                        aria-expanded={menuOpen}
                        aria-controls="public-menu"
                        aria-label={menuOpen ? 'Close menu' : 'Open menu'}
                        className="-mr-2 flex size-11 items-center justify-center rounded-md transition-colors hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none min-[1180px]:hidden"
                        onClick={toggleMenu}
                    >
                        <span
                            aria-hidden={true}
                            className="relative block h-4.5 w-6"
                        >
                            <span
                                className={cn(
                                    'absolute right-0 h-0.5 w-full rounded-full bg-foreground transition-all duration-300 ease-in-out motion-reduce:transition-none',
                                    menuOpen
                                        ? 'top-[calc(50%-1px)] rotate-45'
                                        : 'top-0',
                                )}
                            />
                            <span
                                className={cn(
                                    'absolute top-[calc(50%-1px)] right-0 h-0.5 w-full origin-right rounded-full bg-foreground transition-transform duration-300 ease-in-out motion-reduce:transition-none',
                                    menuOpen ? 'scale-x-0' : 'scale-x-100',
                                )}
                            />
                            <span
                                className={cn(
                                    'absolute right-0 h-0.5 w-full rounded-full bg-foreground transition-all duration-300 ease-in-out motion-reduce:transition-none',
                                    menuOpen
                                        ? 'bottom-[calc(50%-1px)] -rotate-45'
                                        : 'bottom-0',
                                )}
                            />
                        </span>
                    </button>
                </div>

                <div
                    id="public-menu-panel"
                    className={cn(
                        'absolute inset-x-0 top-20 z-10 hidden bg-background shadow-[0_24px_40px_-32px_rgb(0_0_0/0.25)] transition-[opacity,transform,visibility] duration-450 ease-[cubic-bezier(.2,.7,.2,1)] motion-reduce:transition-none min-[1180px]:block',
                        discoverOpen
                            ? 'visible translate-y-0 opacity-100'
                            : 'invisible -translate-y-3 opacity-0',
                    )}
                >
                    <div className="grid grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_minmax(0,1fr)] gap-[clamp(2rem,4vw,4.5rem)] px-8 pt-12 pb-14">
                        <div className="flex flex-col gap-4">
                            <p className="text-[0.9375rem] font-semibold tracking-[0.04em] text-muted-foreground uppercase">
                                Discover
                            </p>
                        </div>
                        <ul className="flex flex-col border-t border-border">
                            {discoverLinks.map((link, index) => (
                                <li
                                    key={link.label}
                                    className={cn(
                                        'border-b border-border transition-[opacity,transform] duration-500 motion-reduce:transition-none',
                                        discoverOpen
                                            ? 'translate-y-0 opacity-100'
                                            : 'translate-y-2 opacity-0',
                                    )}
                                    style={{
                                        transitionDelay: discoverOpen
                                            ? `${80 + index * 60}ms`
                                            : '0ms',
                                    }}
                                >
                                    <Link
                                        href={link.href}
                                        className="flex items-center justify-between gap-4 py-3.5 font-display text-[clamp(1.125rem,1.3vw,1.25rem)] transition-[padding,color] hover:pl-2 hover:text-muted-foreground motion-reduce:transition-none"
                                    >
                                        {link.label}
                                        {link.label === 'Showroom' && (
                                            <ChevronRight
                                                strokeWidth={1.5}
                                                aria-hidden={true}
                                                className="size-4.5 shrink-0"
                                            />
                                        )}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                        <div className="aspect-4/3 overflow-hidden rounded-md bg-muted">
                            <img
                                alt=""
                                className="size-full object-cover"
                                src="/images/site/discover-menu.jpg"
                                loading="lazy"
                            />
                        </div>
                    </div>
                </div>
            </header>

            <div
                aria-hidden={true}
                className={cn(
                    'fixed inset-0 z-40 hidden bg-black/35 transition-opacity duration-350 motion-reduce:transition-none min-[1180px]:block',
                    discoverOpen
                        ? 'opacity-100'
                        : 'pointer-events-none opacity-0',
                )}
                onClick={() => setDiscoverOpen(false)}
            />

            <div
                id="public-menu"
                role="dialog"
                aria-label="Menu"
                aria-modal={menuOpen}
                className={cn(
                    'fixed inset-x-0 top-20 bottom-0 z-40 overflow-hidden bg-background transition-[translate,visibility] duration-600 ease-in-out motion-reduce:transition-none min-[1180px]:hidden',
                    menuOpen
                        ? 'visible translate-0'
                        : 'invisible max-[575px]:-translate-y-[101%] min-[576px]:translate-x-[101%]',
                )}
            >
                <div className="flex h-full flex-col overflow-auto px-5 pt-2 pb-8">
                    <Link
                        href={primaryLinks[0].href}
                        className="flex min-h-16 items-center border-b border-border font-display text-2xl font-light uppercase"
                    >
                        {primaryLinks[0].label}
                    </Link>
                    <button
                        type="button"
                        aria-expanded={menuSectionOpen}
                        aria-controls="public-menu-section"
                        className="group flex min-h-16 w-full cursor-pointer items-center justify-between gap-4 border-b border-border text-left font-display text-2xl font-light uppercase"
                        onClick={() => setMenuSectionOpen(true)}
                    >
                        Discover
                        <ChevronRight
                            strokeWidth={1.5}
                            aria-hidden={true}
                            className="size-6 shrink-0 transition-transform duration-400 ease-out group-hover:translate-x-1 motion-reduce:transition-none"
                        />
                    </button>
                    {primaryLinks.slice(1).map((link) => (
                        <Link
                            key={link.label}
                            href={link.href}
                            className="flex min-h-16 items-center border-b border-border font-display text-2xl font-light uppercase"
                        >
                            {link.label}
                        </Link>
                    ))}
                    <div className="mt-7 flex flex-col gap-3 text-base font-semibold">
                        {auth.user ? (
                            <Link
                                href={dashboard()}
                                className="rounded-md bg-foreground p-4.5 text-center text-background"
                            >
                                My account
                            </Link>
                        ) : (
                            <>
                                <Link
                                    href={register()}
                                    className="rounded-md bg-foreground p-4.5 text-center text-background"
                                >
                                    Sign up
                                </Link>
                                <Link
                                    href={login()}
                                    className="rounded-md border border-foreground p-4.5 text-center"
                                >
                                    Login
                                </Link>
                            </>
                        )}
                    </div>
                </div>

                <div
                    id="public-menu-section"
                    inert={!menuSectionOpen}
                    className={cn(
                        'absolute inset-0 flex flex-col overflow-auto bg-background px-5 pt-2 pb-8 transition-[clip-path] duration-400 ease-in-out motion-reduce:transition-none',
                        menuSectionOpen
                            ? '[clip-path:inset(0)]'
                            : 'pointer-events-none [clip-path:inset(0_0_0_100%)]',
                    )}
                >
                    <button
                        type="button"
                        className="flex min-h-16 w-full cursor-pointer items-center gap-3 border-b border-border text-left text-[0.9375rem] font-semibold tracking-[0.04em] text-muted-foreground uppercase"
                        onClick={() => setMenuSectionOpen(false)}
                    >
                        <ChevronLeft
                            strokeWidth={1.5}
                            aria-hidden={true}
                            className="size-5 shrink-0"
                        />
                        Discover
                    </button>
                    {discoverLinks.map((link) => (
                        <Link
                            key={link.label}
                            href={link.href}
                            className="flex min-h-16 items-center border-b border-border font-display text-2xl font-light uppercase"
                        >
                            {link.label}
                        </Link>
                    ))}
                </div>
            </div>
        </>
    );
}
