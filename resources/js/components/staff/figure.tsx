import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** One number at the top of a page. */
export function Figure({
    title,
    icon: Icon,
    value,
    full,
    children,
    className,
}: {
    title: string;
    icon: LucideIcon;
    value: string;
    /** The exact amount, on hover. */
    full?: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={cn(
                'min-w-0 rounded-md border border-neutral-200 p-3.5 lg:p-5',
                className,
            )}
        >
            <div className="flex items-start justify-between gap-2">
                <h2 className="text-[13px] font-semibold lg:text-xs lg:font-bold lg:tracking-[0.05em] lg:uppercase">
                    {title}
                </h2>
                <Icon
                    aria-hidden={true}
                    className="hidden size-[18px] shrink-0 text-quiet lg:block"
                />
            </div>
            <p
                title={full}
                className="mt-1 font-display text-[19px] leading-8 font-semibold tracking-[-0.03em] break-words sm:text-[22px] lg:mt-2 xl:text-[26px]"
            >
                {value}
            </p>
            <p className="mt-1 text-[13px] text-quiet">{children}</p>
        </section>
    );
}
