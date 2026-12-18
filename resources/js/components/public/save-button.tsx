import { Link, usePage } from '@inertiajs/react';
import { Heart } from 'lucide-react';
import { cn } from '@/lib/utils';
import { login } from '@/routes';

/**
 * Saving a stone needs an account, so for a guest the heart opens the sign
 * in page. Signed-in clients will save from their own catalog.
 */
export function SaveButton({
    name,
    className,
    iconClassName,
}: {
    name: string;
    className?: string;
    iconClassName?: string;
}) {
    const { auth } = usePage().props;

    if (auth.user) {
        return null;
    }

    return (
        <Link
            href={login()}
            aria-label={`Save ${name} (log in first)`}
            title="Log in to save"
            className={cn(
                'grid size-9 shrink-0 cursor-pointer place-items-center rounded-md transition-opacity hover:opacity-60 active:scale-90',
                className,
            )}
        >
            <Heart className={cn('size-5', iconClassName)} aria-hidden />
        </Link>
    );
}
