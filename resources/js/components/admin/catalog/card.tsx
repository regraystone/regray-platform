import { Archive, Eye, Pencil, RotateCcw } from 'lucide-react';
import type { ReactNode } from 'react';
import { EmptyRow } from '@/components/staff/ui';
import { cn } from '@/lib/utils';

/** The cards of a page such as Brands, two to a row, or what it says without any. */
export function CardGrid({
    empty,
    children,
}: {
    empty: string | null;
    children: ReactNode;
}) {
    return empty !== null ? (
        <div className="rounded-md border border-neutral-200">
            <EmptyRow>{empty}</EmptyRow>
        </div>
    ) : (
        <ul className="grid gap-4 sm:grid-cols-2 sm:gap-6">{children}</ul>
    );
}

/** The wide picture of a card and its details, dark until it loads. `children` go over it. */
export function CardCover({
    image,
    children,
}: {
    image: string | null;
    children?: ReactNode;
}) {
    return (
        <div className="relative grid aspect-[16/9] w-full place-items-center overflow-hidden bg-neutral-900">
            {image && (
                <img
                    src={image}
                    alt=""
                    loading="lazy"
                    className="absolute inset-0 size-full object-cover"
                />
            )}
            {children}
        </div>
    );
}

const cardButton =
    'inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md px-3 text-sm font-semibold outline-none hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-950';

/** One card: its cover, name, a line under it, its status and its buttons. An archived one has only View and Restore. */
export function CatalogCard({
    name,
    text,
    cover,
    status,
    note,
    isArchived,
    onView,
    onEdit,
    onArchive,
    onRestore,
}: {
    name: string;
    text: string;
    cover: ReactNode;
    status: ReactNode;
    /** Beside the status. */
    note: string;
    isArchived: boolean;
    onView: () => void;
    onEdit: () => void;
    onArchive: () => void;
    onRestore: () => void;
}) {
    return (
        <li className="flex min-w-0 flex-col overflow-hidden rounded-md border border-neutral-200">
            {/* Opens View for the mouse; the keyboard has the View button. */}
            <div aria-hidden={true} onClick={onView} className="cursor-pointer">
                {cover}
            </div>
            <div className="flex flex-1 flex-col gap-3 p-4">
                <div>
                    <h2 className="font-sans text-lg leading-tight font-bold break-words">
                        {name}
                    </h2>
                    <p className="mt-1 line-clamp-2 text-sm text-quiet">
                        {text}
                    </p>
                </div>
                <div className="mt-auto flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-quiet">
                    {status}
                    {note}
                </div>
            </div>
            <div className="flex items-center gap-1 border-t border-neutral-200 p-2">
                <button type="button" onClick={onView} className={cardButton}>
                    <Eye aria-hidden={true} className="size-4" />
                    View<span className="sr-only"> {name}</span>
                </button>
                {isArchived ? (
                    <button
                        type="button"
                        onClick={onRestore}
                        className={cardButton}
                    >
                        <RotateCcw aria-hidden={true} className="size-4" />
                        Restore<span className="sr-only"> {name}</span>
                    </button>
                ) : (
                    <>
                        <button
                            type="button"
                            onClick={onEdit}
                            className={cardButton}
                        >
                            <Pencil aria-hidden={true} className="size-4" />
                            Edit<span className="sr-only"> {name}</span>
                        </button>
                        <button
                            type="button"
                            onClick={onArchive}
                            className={cn(
                                cardButton,
                                'ml-auto text-red-700 hover:bg-red-50',
                            )}
                        >
                            <Archive aria-hidden={true} className="size-4" />
                            Archive<span className="sr-only"> {name}</span>
                        </button>
                    </>
                )}
            </div>
        </li>
    );
}

/** A link on a details view that opens in a new tab. */
export function OutLink({
    href,
    children,
}: {
    href: string;
    children: ReactNode;
}) {
    return (
        <a
            href={href}
            target="_blank"
            rel="noopener noreferrer"
            className="break-all underline underline-offset-4"
        >
            {children}
            <span className="sr-only"> (opens in a new tab)</span>
        </a>
    );
}
