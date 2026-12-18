import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { SiteFooter } from '@/components/public/site-footer';
import { SiteHeader } from '@/components/public/site-header';
import { register } from '@/routes';

/**
 * The public website's frame: the header, the page, the footer and the
 * "Start your project" button, which guests use to create their account.
 */
export default function PublicLayout({ children }: { children: ReactNode }) {
    const { auth } = usePage().props;

    return (
        <div className="min-h-screen bg-background text-foreground [--color-muted-foreground:oklch(0.45_0_0)]">
            <a
                href="#main"
                className="sr-only rounded-md bg-foreground px-4.5 py-3 text-sm text-background focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-60"
            >
                Skip to content
            </a>
            <SiteHeader />
            <main id="main">{children}</main>
            <SiteFooter />
            {!auth.user && (
                <Link
                    href={register()}
                    className="fixed right-[max(1rem,env(safe-area-inset-right,0px))] bottom-[max(1rem,env(safe-area-inset-bottom,0px))] z-30 flex min-h-13 items-center gap-2.5 rounded-full bg-foreground px-6 py-3.5 text-base font-semibold text-background shadow-[0_8px_24px_rgb(0_0_0/0.18)] transition-colors hover:bg-black"
                >
                    Start your project
                </Link>
            )}
        </div>
    );
}
