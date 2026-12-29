import { Link, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { staffButton } from '@/components/staff/ui';
import { cn, withQuery } from '@/lib/utils';
import type { Paging as PagingData } from '@/types/marketing';

/** The first and last page, and the ones around the open one. A gap is null. */
function numbers(page: number, last: number): (number | null)[] {
    const shown = [1, page - 1, page, page + 1, last].filter(
        (number, index, all) =>
            number >= 1 && number <= last && all.indexOf(number) === index,
    );

    return shown.flatMap((number, index) =>
        index > 0 && number - shown[index - 1] > 1 ? [null, number] : [number],
    );
}

/**
 * "Showing 11 to 20 of 34", and buttons for the pages. `list` is the id of
 * the list it turns, and `param` its page in the address, when a page has two.
 */
export function Paging({
    paging,
    list,
    param = 'page',
}: {
    paging: PagingData;
    list: string;
    param?: string;
}) {
    const { url } = usePage();
    const { page, last, from, to, total } = paging;

    if (last === 1) {
        return null;
    }

    const button = (to: number, content: ReactNode, label: string) => {
        const isOpen = to === page;
        const className = staffButton({
            variant: isOpen ? 'solid' : 'outline',
            size: 'tap',
            className: 'min-w-11',
        });

        return to < 1 || to > last ? (
            <button
                type="button"
                disabled
                aria-label={label}
                className={className}
            >
                {content}
            </button>
        ) : (
            <Link
                href={withQuery(url, { [param]: to === 1 ? null : to })}
                aria-label={label}
                aria-current={isOpen ? 'page' : undefined}
                preserveState
                preserveScroll
                onSuccess={() =>
                    document.getElementById(list)?.scrollIntoView()
                }
                className={className}
            >
                {content}
            </Link>
        );
    };

    return (
        <nav
            aria-label="Pages"
            className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-[13px] text-quiet lg:px-5"
        >
            <p>
                Showing {from} to {to} of {total}
            </p>
            <ul className="flex items-center gap-1">
                <li>
                    {button(
                        page - 1,
                        <ChevronLeft aria-hidden={true} className="size-4" />,
                        'Previous page',
                    )}
                </li>
                {numbers(page, last).map((number, index) => (
                    <li
                        key={number ?? `gap-${index}`}
                        className={cn(
                            'max-sm:hidden',
                            number === null && 'px-1',
                        )}
                    >
                        {number === null
                            ? '…'
                            : button(number, number, `Page ${number}`)}
                    </li>
                ))}
                <li className="px-2 sm:hidden">
                    Page {page} of {last}
                </li>
                <li>
                    {button(
                        page + 1,
                        <ChevronRight aria-hidden={true} className="size-4" />,
                        'Next page',
                    )}
                </li>
            </ul>
        </nav>
    );
}
