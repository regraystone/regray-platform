import { Link, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useEffect, useId, useLayoutEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Badge, Panel, StaffButton, staffButton } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import type { Tone, WaitingItem } from '@/types/marketing';

/*
 * What the pages where one person decides share: the Owner's approvals, the
 * Records Coordinator's order checks and recorded approvals, the Operations
 * Coordinator's job orders, the Installation Coordinator's assignments, and
 * the Project Coordinator's projects.
 */

/** How many wait, beside the title on a phone. */
export function WaitingCount({ count }: { count: number }) {
    return (
        count > 0 && (
            <span className="lg:hidden">
                <Badge label={`${count} waiting`} tone="amber" />
            </span>
        )
    );
}

/** The one after this, and the first after the last. */
export function nextOf(items: WaitingItem[], url?: string) {
    const next = items[items.findIndex((item) => item.url === url) + 1];

    return next ?? items.find((item) => item.url !== url);
}

/** Opens the one after this, and the first after the last. */
export function NextWaiting({
    items,
    url,
    label,
    children,
}: {
    items: WaitingItem[];
    /** The one that is open. It may not wait any more. */
    url?: string;
    /** "Next order". A phone shows only "Next". */
    label: string;
    /** Another button, before it. */
    children?: ReactNode;
}) {
    const index = items.findIndex((item) => item.url === url);
    const next = items[index + 1] ?? items[0];

    return (
        <div className="flex items-center gap-3">
            {index >= 0 && (
                <span className="text-sm text-quiet max-lg:hidden">
                    {index + 1} of {items.length} waiting
                </span>
            )}
            {children}
            {next && next.url !== url && (
                <Link
                    href={next.url}
                    aria-label={label}
                    className={staffButton({
                        variant: 'outline',
                        className: 'max-lg:px-3.5 max-lg:text-xs',
                    })}
                >
                    <span className="lg:hidden">Next</span>
                    <span className="max-lg:hidden">{label}</span>
                    <ArrowRight aria-hidden={true} className="size-4" />
                </Link>
            )}
        </div>
    );
}

/** The columns of the page: what waits, the one that is open, and the decision. */
export const decisionGrid =
    'flex flex-col gap-5 lg:grid lg:grid-cols-[minmax(0,1fr)_320px] lg:items-start lg:gap-6 xl:grid-cols-[240px_minmax(0,1fr)_320px]';

/** The box with the decision. */
export const decisionBox =
    'flex flex-col gap-3 rounded-md border border-neutral-200 p-4 lg:gap-4 lg:border-neutral-900 lg:p-6 lg:ring-1 lg:ring-neutral-900';

/** The right column stays in view, and scrolls by itself when it is taller than the screen. */
export const decisionSide =
    'lg:sticky lg:top-22 lg:max-h-[calc(100dvh-7rem)] lg:overflow-y-auto lg:[&_:is(a,button)]:scroll-my-2 lg:[scrollbar-width:thin] lg:[&>*]:shrink-0';

/** How many more cards are drawn each time the list nears its end. */
const BATCH = 12;

/** Where each list of each page was: opening a card draws the page again. */
const kept = new Map<string, { top: number; left: number; shown: number }>();

/**
 * Everything that waits, on a wide screen. The list is as tall as a whole
 * number of cards and stops at the edge of one, so no card is ever cut.
 */
export function WaitingQueue({
    items,
    url,
    title = 'Waiting for you',
    tone = 'amber',
    className,
}: {
    items: WaitingItem[];
    url?: string;
    title?: string;
    tone?: Tone;
    className?: string;
}) {
    const id = useId();
    const place = `${usePage().component} ${title}`;
    const list = useRef<HTMLElement>(null);
    const active = items.findIndex((item) => item.url === url);
    const [shown, setShown] = useState(() =>
        Math.max(active + 1 + BATCH, kept.get(place)?.shown ?? 0),
    );
    const hasMore = shown < items.length;
    // Watched again when it changes: someone else may have handled that card.
    const lastUrl = items[shown - 1]?.url;

    // Back to where the list was, then to the open card if that is out of view.
    useLayoutEffect(() => {
        const box = list.current;

        if (!box) {
            return;
        }

        box.scrollTo(kept.get(place) ?? { top: 0, left: 0 });

        const card = box.querySelector('[aria-current]');

        if (!card) {
            return;
        }

        const inner = card.getBoundingClientRect();
        const outer = box.getBoundingClientRect();
        box.scrollBy({
            top:
                Math.min(0, inner.top - outer.top) +
                Math.max(0, inner.bottom - outer.bottom),
            left:
                Math.min(0, inner.left - outer.left) +
                Math.max(0, inner.right - outer.right),
        });
    }, [place, url]);

    // The next cards are drawn just before the last one comes into view.
    useEffect(() => {
        const last = list.current?.lastElementChild;

        if (!hasMore || !last) {
            return;
        }

        const observer = new IntersectionObserver(
            ([entry]) =>
                entry.isIntersecting && setShown((count) => count + BATCH),
            { root: list.current, rootMargin: '300px' },
        );
        observer.observe(last);

        return () => observer.disconnect();
    }, [shown, hasMore, lastUrl]);

    const keep = () => {
        const { scrollTop: top = 0, scrollLeft: left = 0 } = list.current ?? {};
        kept.set(place, { top, left, shown });
    };

    return (
        <section
            aria-labelledby={id}
            className={cn(
                'hidden min-w-0 lg:col-span-2 lg:flex lg:flex-col lg:gap-2.5 xl:sticky xl:top-22 xl:col-span-1 xl:[--room:calc(100dvh-16.5rem)]',
                className,
            )}
        >
            <div className="flex min-h-7 items-center gap-2">
                <h2 id={id} className="font-sans text-base font-semibold">
                    {title}
                </h2>
                <Badge label={String(items.length)} tone={tone} />
            </div>
            {/* A card and its gap are 8.875rem. The list never gets lower than one card. */}
            <nav
                ref={list}
                onScroll={keep}
                aria-labelledby={id}
                className="relative -m-1 flex snap-x snap-mandatory scroll-p-1 [scrollbar-width:thin] gap-2.5 overflow-x-auto p-1 xl:-mr-4 xl:max-h-[calc(max(round(down,var(--room)_+_0.625rem,8.875rem),8.875rem)_-_0.125rem)] xl:snap-y xl:[scrollbar-gutter:stable] xl:flex-col xl:overflow-x-hidden xl:overflow-y-auto"
            >
                {items.slice(0, shown).map((item) => (
                    <WaitingCard
                        key={item.url}
                        item={item}
                        active={item.url === url}
                    />
                ))}
            </nav>
        </section>
    );
}

function WaitingCard({ item, active }: { item: WaitingItem; active: boolean }) {
    const quiet = active ? 'text-neutral-300' : 'text-quiet';

    return (
        <Link
            href={item.url}
            aria-current={active ? 'true' : undefined}
            className={cn(
                'flex h-33 min-w-0 shrink-0 basis-[calc((100%-1.25rem)/3)] snap-start flex-col gap-1.5 rounded-md border px-4 py-3.5 outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-1 xl:basis-auto',
                active
                    ? 'border-neutral-900 bg-neutral-900 text-neutral-50'
                    : 'border-neutral-200 hover:bg-neutral-50',
            )}
        >
            <span className={cn('flex justify-between gap-2 text-xs', quiet)}>
                <span className="truncate font-bold tracking-[0.05em] uppercase">
                    {item.kind}
                </span>
                <span className="shrink-0">{item.waiting}</span>
            </span>
            <span title={item.heading} className="truncate font-semibold">
                {item.heading}
            </span>
            <span
                title={item.who}
                className={cn('truncate text-[13px]', quiet)}
            >
                {item.who}
            </span>
            <span
                title={item.amount}
                className="truncate font-display text-[17px] font-medium"
            >
                {item.amount}
            </span>
        </Link>
    );
}

/** The others that wait, on a phone. */
export function NextInLine({
    items,
    url,
    className,
}: {
    items: WaitingItem[];
    url?: string;
    className?: string;
}) {
    const others = items.filter((item) => item.url !== url);

    return (
        others.length > 0 && (
            <Panel title="Next in line" className={cn('lg:hidden', className)}>
                <ul className="divide-y divide-neutral-200">
                    {others.map((item) => (
                        <li key={item.url}>
                            <Link
                                href={item.url}
                                className="flex items-center justify-between gap-3 px-4 py-3"
                            >
                                <span className="min-w-0">
                                    <span className="block font-semibold">
                                        {item.heading}
                                    </span>
                                    <span className="block text-[13px] text-quiet">
                                        {item.who}
                                        {item.waiting &&
                                            `, waiting ${item.waiting}`}
                                    </span>
                                </span>
                                <span className="shrink-0 font-semibold">
                                    {item.amount}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            </Panel>
        )
    );
}

/** On a phone the window comes up from the bottom. */
export const sheetClass =
    'max-sm:top-auto max-sm:bottom-0 max-sm:max-w-full max-sm:translate-y-0 max-sm:rounded-t-xl max-sm:rounded-b-none max-sm:border-0 max-sm:px-4 max-sm:pt-5 max-sm:pb-6';

/** Cancel and the action: side by side, or stacked with the action first on a phone. */
export function DialogButtons({
    confirm,
    cancel = 'Cancel',
    disabled,
    onConfirm,
    onCancel,
}: {
    confirm: string;
    cancel?: string;
    disabled: boolean;
    onConfirm: () => void;
    onCancel: () => void;
}) {
    return (
        <div className="flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:justify-end">
            <StaffButton
                variant="outline"
                onClick={onCancel}
                className="max-sm:min-h-12"
            >
                {cancel}
            </StaffButton>
            <StaffButton
                disabled={disabled}
                onClick={onConfirm}
                className="max-sm:min-h-12"
            >
                {confirm}
            </StaffButton>
        </div>
    );
}

/** Label and amount, one to a line. */
export function Rows({
    rows,
    className,
}: {
    rows: [string, string][];
    className?: string;
}) {
    return (
        <dl className={className}>
            {rows.map(([label, value]) => (
                <div
                    key={label}
                    className="flex justify-between gap-3 py-1.5 text-sm"
                >
                    <dt className="text-neutral-600">{label}</dt>
                    <dd className="text-right font-semibold">{value}</dd>
                </div>
            ))}
        </dl>
    );
}
