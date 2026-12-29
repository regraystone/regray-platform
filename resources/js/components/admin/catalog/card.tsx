import { ImageIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { EmptyRow } from '@/components/staff/ui';

/** The cards of a card grid page, such as Brands. */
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
        <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">{children}</ul>
    );
}

/** One card: its picture, its name and what it says, its switch and its actions. */
export function CatalogCard({
    image,
    contain = false,
    title,
    lines,
    badge,
    toggle,
    actions,
}: {
    image: string | null;
    /** A logo shows whole, on white. */
    contain?: boolean;
    title: string;
    lines: ReactNode[];
    badge: ReactNode;
    toggle: ReactNode;
    actions: ReactNode;
}) {
    return (
        <li className="flex flex-col overflow-hidden rounded-md border border-neutral-200">
            <div className="grid aspect-[16/9] place-items-center border-b border-neutral-200 bg-neutral-50">
                {image ? (
                    <img
                        src={image}
                        alt=""
                        className={
                            contain
                                ? 'max-h-full max-w-full object-contain p-6'
                                : 'size-full object-cover'
                        }
                    />
                ) : (
                    <ImageIcon
                        aria-hidden={true}
                        className="size-6 text-quiet"
                    />
                )}
            </div>
            <div className="flex flex-1 flex-col gap-1 px-4 pt-3">
                <div className="flex items-start justify-between gap-2">
                    <h2 className="font-semibold break-words">{title}</h2>
                    {badge}
                </div>
                {lines.map((line, index) => (
                    <p key={index} className="text-[13px] text-quiet">
                        {line}
                    </p>
                ))}
            </div>
            <div className="flex items-center justify-between gap-2 px-2 pt-1 pb-2 pl-4">
                {toggle}
                {actions}
            </div>
        </li>
    );
}
