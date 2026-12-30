import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** Labels and their values, one under the other. Rows without a value are left out. */
export function Details({
    rows,
    lined = false,
}: {
    rows: [string, ReactNode][];
    /** In a window: between full lines. */
    lined?: boolean;
}) {
    return (
        <dl
            className={cn(
                'flex flex-col divide-y',
                lined
                    ? 'divide-neutral-200 border-y border-neutral-200 text-sm'
                    : 'divide-dashed divide-neutral-300',
            )}
        >
            {rows
                .filter(([, value]) => value)
                .map(([label, value]) => (
                    <div
                        key={label}
                        className={cn(
                            'flex justify-between gap-6 py-2.5',
                            !lined && 'first:pt-0 last:pb-0',
                        )}
                    >
                        <dt className="shrink-0 text-[13px] text-quiet">
                            {label}
                        </dt>
                        <dd className="min-w-0 text-right font-semibold break-words">
                            {value}
                        </dd>
                    </div>
                ))}
        </dl>
    );
}
