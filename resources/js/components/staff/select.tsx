import { ChevronDown } from 'lucide-react';
import type { ComponentProps } from 'react';
import { inputClass } from '@/components/staff/ui';
import { cn } from '@/lib/utils';

/** The browser's own select, drawn like the other fields. */
export function Select({ className, ...props }: ComponentProps<'select'>) {
    return (
        <span className="relative block">
            <select
                className={cn(
                    inputClass,
                    'cursor-pointer appearance-none truncate pr-10',
                    className,
                )}
                {...props}
            />
            <ChevronDown
                aria-hidden={true}
                className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-quiet"
            />
        </span>
    );
}
