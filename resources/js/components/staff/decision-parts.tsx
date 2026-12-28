import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useId } from 'react';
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
}: {
    items: WaitingItem[];
    /** The one that is open. It may not wait any more. */
    url?: string;
    /** "Next order". A phone shows only "Next". */
    label: string;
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

/** Everything that waits, on a wide screen. */
export function WaitingQueue({
    items,
    url,
    title = 'Waiting for you',
    tone = 'amber',
}: {
    items: WaitingItem[];
    url?: string;
    title?: string;
    tone?: Tone;
}) {
    const id = useId();

    return (
        <section
            aria-labelledby={id}
            className="hidden lg:col-span-2 lg:flex lg:flex-col lg:gap-2.5 xl:col-span-1"
        >
            <div className="flex min-h-7 items-center gap-2">
                <h2 id={id} className="font-sans text-base font-semibold">
                    {title}
                </h2>
                <Badge label={String(items.length)} tone={tone} />
            </div>
            <nav
                aria-labelledby={id}
                className="flex gap-2.5 overflow-x-auto p-px xl:flex-col xl:overflow-visible xl:p-0"
            >
                {items.map((item) => (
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
                'flex min-w-[220px] shrink-0 flex-col gap-1.5 rounded-md border px-4 py-3.5 outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2',
                active
                    ? 'border-neutral-900 bg-neutral-900 text-neutral-50'
                    : 'border-neutral-200 hover:bg-neutral-50',
            )}
        >
            <span className={cn('flex justify-between gap-2 text-xs', quiet)}>
                <span
                    className={cn(
                        'font-bold tracking-[0.05em] uppercase',
                        item.kind === 'Revision' &&
                            (active ? 'text-violet-200' : 'text-violet-700'),
                        item.kind === 'Refund' &&
                            (active ? 'text-amber-200' : 'text-amber-800'),
                    )}
                >
                    {item.kind}
                </span>
                <span>{item.waiting}</span>
            </span>
            <span className="font-semibold">{item.heading}</span>
            <span className={cn('text-[13px]', quiet)}>{item.who}</span>
            <span className="font-display text-[17px] font-medium">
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
