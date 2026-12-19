import { Gem } from 'lucide-react';
import { cn } from '@/lib/utils';

/** The stone or furniture of a project. Beside its name, so it needs no text of its own. */
export function ProjectPhoto({
    src,
    className,
}: {
    src: string | null;
    className?: string;
}) {
    return src ? (
        <img
            src={src}
            alt=""
            loading="lazy"
            className={cn('shrink-0 rounded-md object-cover', className)}
        />
    ) : (
        <span
            className={cn(
                'grid shrink-0 place-items-center rounded-md bg-neutral-100 text-quiet',
                className,
            )}
        >
            <Gem aria-hidden={true} className="size-4" />
        </span>
    );
}
