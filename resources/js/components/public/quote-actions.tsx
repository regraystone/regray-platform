import { Link, usePage } from '@inertiajs/react';
import { Heart } from 'lucide-react';
import { dashboard, login } from '@/routes';

const quote =
    'flex items-center justify-center bg-foreground text-[0.8125rem] font-semibold tracking-[0.1em] text-background uppercase transition-colors hover:bg-foreground/85';
const save =
    'flex items-center gap-2 border border-foreground px-5 text-[0.8125rem] font-semibold tracking-[0.1em] uppercase transition-colors hover:bg-muted';

/**
 * "Ask a quote" and "Save". Both need an account, so a guest goes to the
 * sign in page; a signed-in client goes to their account.
 */
function Actions({ height }: { height: string }) {
    const { auth } = usePage().props;
    const href = auth.user ? dashboard() : login();

    return (
        <div className="grid grid-cols-[1fr_auto] gap-2">
            <Link href={href} className={`${quote} ${height}`}>
                Ask a quote
            </Link>
            <Link href={href} className={`${save} ${height}`}>
                <Heart className="size-4" aria-hidden />
                Save
            </Link>
        </div>
    );
}

/** The actions beside the details on a large screen. */
export function QuoteActions() {
    return (
        <div className="hidden lg:block">
            <Actions height="h-14" />
        </div>
    );
}

/** The same actions, kept at the bottom of a phone or tablet screen. */
export function QuoteBar() {
    return (
        <div className="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-background px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] lg:hidden">
            <Actions height="h-13" />
        </div>
    );
}
