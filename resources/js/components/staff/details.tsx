import type { ReactNode } from 'react';

/** Labels and their values, one under the other. Rows without a value are left out. */
export function Details({ rows }: { rows: [string, ReactNode][] }) {
    return (
        <dl className="flex flex-col divide-y divide-dashed divide-neutral-300">
            {rows
                .filter(([, value]) => value)
                .map(([label, value]) => (
                    <div
                        key={label}
                        className="flex justify-between gap-6 py-2.5 first:pt-0 last:pb-0"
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
