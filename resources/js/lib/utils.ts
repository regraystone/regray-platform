import type { InertiaLinkProps } from '@inertiajs/react';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(url: NonNullable<InertiaLinkProps['href']>): string {
    return typeof url === 'string' ? url : url.url;
}

/** The address with some of its query changed. Null takes one out. */
export function withQuery(
    url: string,
    changes: Record<string, string | number | null>,
): string {
    const [path, search] = url.split('?');
    const query = new URLSearchParams(search);

    Object.entries(changes).forEach(([key, value]) =>
        value === null ? query.delete(key) : query.set(key, String(value)),
    );

    return query.size > 0 ? `${path}?${query}` : path;
}
