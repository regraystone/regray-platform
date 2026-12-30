import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

/**
 * The search and filters of a list, kept in its address. Text waits a moment
 * before it searches. `url` gives the list's address with the filters asked for.
 */
export function useFilters<T extends { q?: string | null }>(
    filters: T,
    url: (next: T) => string,
) {
    const [search, setSearch] = useState(filters.q ?? '');
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    // What was asked last, so a second change made before the answer keeps the first.
    const asked = useRef(filters);

    useEffect(() => {
        asked.current = filters;
    }, [filters]);
    useEffect(() => () => clearTimeout(timer.current), []);

    const filter = (changes: Partial<T>, q = search) => {
        clearTimeout(timer.current);
        asked.current = { ...asked.current, q, ...changes };
        router.get(
            url(asked.current),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const find = (q: string) => {
        setSearch(q);
        clearTimeout(timer.current);
        timer.current = setTimeout(() => filter({}, q), 300);
    };

    return { search, find, filter };
}
