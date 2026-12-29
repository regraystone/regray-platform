import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { captionClass, inputClass } from '@/components/staff/ui';
import { cn } from '@/lib/utils';

/** The Administrator's pages: the list on the left, the editor in a card on the right. */
export function AdminGrid({
    children,
    side,
}: {
    children: ReactNode;
    side?: ReactNode;
}) {
    return (
        <div className="grid gap-6 pb-28 lg:grid-cols-[minmax(0,1fr)_360px] lg:items-start lg:pb-0">
            <div className="flex min-w-0 flex-col gap-4">{children}</div>
            {side && <aside className="flex flex-col gap-6">{side}</aside>}
        </div>
    );
}

/** A box on the right of an Administrator's page. */
export function SideCard({
    title,
    aside,
    children,
    className,
}: {
    title: ReactNode;
    aside?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={cn('rounded-md border border-neutral-200', className)}
        >
            <div className="flex min-h-[54px] items-center justify-between gap-3 border-b border-neutral-200 px-5 py-2">
                <h2 className="text-base leading-snug font-semibold">
                    {title}
                </h2>
                {aside && <div className="text-[13px] text-quiet">{aside}</div>}
            </div>
            <div className="flex flex-col gap-4 p-5">{children}</div>
        </section>
    );
}

/** A grey box listing what a role can do. */
export function CanList({ title, items }: { title: string; items: string[] }) {
    return (
        <div className="rounded-md bg-neutral-100 px-4 py-3">
            <p className={captionClass}>{title}</p>
            {items.length === 0 ? (
                <p className="mt-2 text-sm text-quiet">Nothing yet.</p>
            ) : (
                <ul className="mt-2 flex list-disc flex-col gap-1 pl-5 text-sm">
                    {items.map((item) => (
                        <li key={item}>{item}</li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/** A label and its value, in a list of facts. */
export function Fact({
    label,
    children,
}: {
    label: string;
    children: ReactNode;
}) {
    return (
        <div className="flex items-baseline justify-between gap-4 border-b border-neutral-100 py-2 text-sm last:border-0">
            <dt className="text-quiet">{label}</dt>
            <dd className="text-right font-semibold">{children}</dd>
        </div>
    );
}

/**
 * The filters of a list in the address, so a link keeps them. Text waits a
 * moment before it searches.
 */
export function useListFilters<T extends Record<string, string | null>>(
    url: string,
    filters: T,
) {
    const [search, setSearch] = useState(filters.q ?? '');
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const apply = (changes: Record<string, string | null>) => {
        const next: Record<string, string> = {};

        Object.entries({ ...filters, q: search, ...changes }).forEach(
            ([key, value]) => {
                if (value) {
                    next[key] = value;
                }
            },
        );

        router.get(url, next, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const find = (q: string) => {
        setSearch(q);
        clearTimeout(timer.current);
        timer.current = setTimeout(() => apply({ q }), 300);
    };

    return { search, find, apply };
}

/** The search box above a list. */
export function SearchField({
    id,
    label,
    value,
    onChange,
    narrow = false,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    /** Beside three filters or more. */
    narrow?: boolean;
}) {
    return (
        <span
            className={cn(
                'relative block min-w-0 flex-1',
                narrow ? 'lg:max-w-[320px]' : 'lg:max-w-[400px]',
            )}
        >
            <label htmlFor={id} className="sr-only">
                {label}
            </label>
            <Search
                aria-hidden={true}
                className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2"
            />
            <input
                id={id}
                type="search"
                placeholder={label}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                className={cn(inputClass, 'pl-10')}
            />
        </span>
    );
}

/** "Lea" from "Lea Gomez". */
export function firstName(name: string): string {
    return name.trim().split(/\s+/u)[0] ?? name;
}
