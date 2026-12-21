import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';

const bubbles = [
    'h-16 w-3/5 self-start',
    'h-11 w-2/5 self-end',
    'h-11 w-1/2 self-start',
];

/** Gray bubbles where messages are still being fetched. */
export function MessagesSkeleton() {
    return bubbles.map((bubble) => (
        <Skeleton
            key={bubble}
            className={cn('shrink-0 motion-reduce:animate-none', bubble)}
        />
    ));
}

/** A chat that was picked from the list and is still being fetched. */
export function ChatSkeleton({
    name,
    className,
}: {
    name: string;
    className?: string;
}) {
    return (
        <section
            aria-label={`Chat, ${name}`}
            aria-busy={true}
            className={cn('flex min-w-0 flex-1 flex-col bg-white', className)}
        >
            <p role="status" className="sr-only">
                Loading the chat
            </p>
            <header className="flex min-h-[72px] shrink-0 flex-col justify-center gap-2 border-b border-neutral-200 px-4 py-3 lg:px-6">
                <h2 className="truncate text-base font-semibold">{name}</h2>
                <Skeleton className="h-3 w-40 motion-reduce:animate-none" />
            </header>
            <div className="flex min-h-0 flex-1 flex-col justify-end gap-5 overflow-hidden px-4 py-6 lg:px-6">
                <MessagesSkeleton />
                <MessagesSkeleton />
            </div>
        </section>
    );
}
