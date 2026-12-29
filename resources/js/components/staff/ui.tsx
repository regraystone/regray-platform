import { cva } from 'class-variance-authority';
import type { VariantProps } from 'class-variance-authority';
import type { ComponentProps, ReactNode } from 'react';
import { cn } from '@/lib/utils';
import type { StatusBadge, Tone } from '@/types/marketing';

/** The staff pages' buttons. Use it on a <button>, <a> or <Link>. */
export const staffButton = cva(
    'inline-flex cursor-pointer items-center justify-center gap-2 rounded-md border text-center font-bold tracking-[0.08em] uppercase transition-colors outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 aria-disabled:pointer-events-none aria-disabled:opacity-50 [&_svg]:shrink-0',
    {
        variants: {
            variant: {
                solid: 'border-neutral-900 bg-neutral-900 text-neutral-50 hover:bg-neutral-800',
                outline:
                    'border-neutral-300 bg-white text-neutral-950 hover:bg-neutral-100',
                danger: 'border-red-700 bg-white text-red-700 hover:bg-red-50',
            },
            size: {
                base: 'min-h-11 px-5 py-2 text-sm',
                small: 'min-h-9 px-3 py-1.5 text-xs',
                // Small text, but still easy to tap.
                tap: 'min-h-11 px-3 py-2 text-xs',
                bar: 'min-h-12 w-full px-5 py-2 text-sm',
            },
        },
        defaultVariants: { variant: 'solid', size: 'base' },
    },
);

export function StaffButton({
    variant,
    size,
    className,
    type = 'button',
    ...props
}: ComponentProps<'button'> & VariantProps<typeof staffButton>) {
    return (
        <button
            type={type}
            className={cn(staffButton({ variant, size }), className)}
            {...props}
        />
    );
}

const tones: Record<Tone, string> = {
    amber: 'border-amber-200 bg-amber-50 text-amber-800',
    blue: 'border-blue-200 bg-blue-50 text-blue-700',
    green: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    rose: 'border-rose-200 bg-rose-50 text-rose-700',
    sky: 'border-sky-200 bg-sky-50 text-sky-700',
    slate: 'border-slate-200 bg-slate-100 text-slate-700',
    violet: 'border-violet-200 bg-violet-50 text-violet-700',
    yellow: 'border-yellow-200 bg-yellow-50 text-yellow-800',
};

export function Badge({ label, tone }: StatusBadge) {
    return (
        <span
            className={cn(
                'inline-block rounded-md border px-2 py-[3px] text-[11px] leading-[14px] font-bold tracking-[0.05em] whitespace-nowrap uppercase',
                tones[tone],
            )}
        >
            {label}
        </span>
    );
}

export function Avatar({
    name,
    className,
}: {
    name: string;
    className?: string;
}) {
    const words = name.trim().split(/\s+/u).filter(Boolean);
    const initials = [words[0], words.length > 1 ? words.at(-1) : undefined]
        .map((word) => Array.from(word ?? '')[0] ?? '')
        .join('')
        .toUpperCase();

    return (
        <span
            aria-hidden={true}
            className={cn(
                'grid size-9 shrink-0 place-items-center rounded-full bg-neutral-900 text-xs font-bold text-neutral-50',
                className,
            )}
        >
            {initials}
        </span>
    );
}

/** The title of a page. On a phone its action moves to the bar at the bottom. */
export function PageHead({
    title,
    children,
    action,
    badge,
    plain = false,
    keepAction = false,
    wideText = false,
}: {
    title: string;
    children?: ReactNode;
    action?: ReactNode;
    badge?: ReactNode;
    /** Without the line under it. */
    plain?: boolean;
    /** The action stays beside the title on a phone. */
    keepAction?: boolean;
    /** With keepAction: the text goes under both on a phone. */
    wideText?: boolean;
}) {
    return (
        <header
            className={cn(
                'flex items-center justify-between gap-6',
                plain
                    ? 'lg:mb-6 lg:items-start'
                    : 'lg:mb-8 lg:border-b lg:border-neutral-200 lg:pb-4',
                wideText && 'max-lg:flex-wrap max-lg:gap-x-2 max-lg:gap-y-1.5',
            )}
        >
            <div className={cn('min-w-0', wideText && 'max-lg:contents')}>
                <div
                    className={cn(
                        'flex flex-wrap items-center gap-3',
                        wideText && 'min-w-min max-lg:flex-1 max-lg:gap-y-1.5',
                    )}
                >
                    <h1 className="text-[26px] leading-tight font-bold tracking-[-0.04em] lg:text-[30px]">
                        {title}
                    </h1>
                    {badge}
                </div>
                {children && (
                    <p
                        className={cn(
                            'mt-1 text-[15px] lg:text-sm',
                            wideText &&
                                'max-lg:order-1 max-lg:mt-0 max-lg:w-full',
                        )}
                    >
                        {children}
                    </p>
                )}
            </div>
            {action && (
                <div className={cn('shrink-0', !keepAction && 'max-lg:hidden')}>
                    {action}
                </div>
            )}
        </header>
    );
}

/** The main action of a page on a phone, kept in reach at the bottom. */
export function ActionBar({ children }: { children: ReactNode }) {
    return (
        <div className="fixed inset-x-0 bottom-0 z-10 flex flex-col gap-2 border-t border-neutral-200 bg-white px-4 pt-3 pb-4 lg:hidden">
            {children}
        </div>
    );
}

/** A titled box. On a phone the title sits above it, unless it is `boxed`. */
export function Panel({
    title,
    aside,
    children,
    className,
    bodyClassName,
    id,
    boxed = false,
}: {
    title: ReactNode;
    aside?: ReactNode;
    children: ReactNode;
    className?: string;
    bodyClassName?: string;
    id?: string;
    /** The title stays inside the box on a phone too. */
    boxed?: boolean;
}) {
    return (
        <section
            id={id}
            className={cn(
                'flex min-w-0 scroll-mt-20 flex-col',
                boxed
                    ? 'rounded-md border border-neutral-200'
                    : 'gap-3 lg:gap-0 lg:rounded-md lg:border lg:border-neutral-200',
                className,
            )}
        >
            <div
                className={cn(
                    'flex items-center justify-between gap-3',
                    boxed
                        ? 'min-h-[54px] border-b border-neutral-200 px-5 py-2'
                        : 'min-h-7 lg:min-h-[54px] lg:border-b lg:border-neutral-200 lg:px-5 lg:py-3',
                )}
            >
                <h2
                    className={cn(
                        'font-semibold',
                        boxed
                            ? 'font-sans text-base leading-snug'
                            : 'text-lg leading-snug tracking-[-0.02em] lg:text-base lg:tracking-normal',
                    )}
                >
                    {title}
                </h2>
                {aside && <div className="text-[13px] text-quiet">{aside}</div>}
            </div>
            <div
                className={cn(
                    !boxed &&
                        'rounded-md border border-neutral-200 lg:rounded-none lg:border-0',
                    bodyClassName,
                )}
            >
                {children}
            </div>
        </section>
    );
}

/** The staff modals' box, which scrolls when it is taller than the screen. */
export const dialogClass =
    'max-h-[calc(100dvh-2rem)] overflow-y-auto bg-white text-neutral-950 scheme-light [&>button:last-child]:z-20';

/** Keep the title and the buttons of such a box in view while it scrolls. */
export const stickyTop =
    'sticky -top-6 z-10 -mt-6 -mb-2 bg-white pt-6 pb-2 shadow-[-6px_0_0_#fff,6px_0_0_#fff]';
export const stickyBottom =
    'sticky -bottom-6 z-10 -mb-6 bg-white pb-6 shadow-[-6px_0_0_#fff,6px_0_0_#fff]';

export const dialogTitleClass =
    'pr-6 font-display text-xl leading-7 font-normal';

/** A small grey heading inside a box or a modal. */
export const captionClass =
    'text-[13px] font-bold tracking-[0.05em] text-quiet uppercase';

export const labelClass =
    'text-xs leading-4 font-bold tracking-[0.05em] uppercase';

export const inputClass =
    'block min-h-11 w-full border border-neutral-300 bg-white px-3 py-2 text-base text-neutral-950 outline-none placeholder:text-quiet focus:border-neutral-950 focus:ring-1 focus:ring-neutral-950 disabled:bg-neutral-100 disabled:text-quiet aria-invalid:border-red-700 lg:text-sm';

/** A labelled field with its error. `children` is the input, with the same id. */
export function Field({
    id,
    label,
    optional = false,
    error,
    hint,
    children,
    className,
}: {
    id: string;
    label: string;
    optional?: boolean;
    error?: string;
    hint?: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('flex min-w-0 flex-col gap-1.5', className)}>
            <label htmlFor={id} className={labelClass}>
                {label}
            </label>
            {children}
            {optional && !error && (
                <p className="text-xs text-quiet">Optional</p>
            )}
            {hint && !error && <p className="text-[13px] text-quiet">{hint}</p>}
            <FieldError message={error} />
        </div>
    );
}

export function FieldError({ message }: { message?: string }) {
    return message ? (
        <p role="alert" className="text-[13px] font-medium text-red-700">
            {message}
        </p>
    ) : null;
}

/** The tabs over a list: an underline on a wide screen, buttons on a phone. */
export function tabClass(active: boolean): string {
    return cn(
        'flex min-h-11 shrink-0 items-center gap-2 rounded-md border px-3.5 text-sm outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 lg:-mb-px lg:rounded-none lg:border-0 lg:border-b-2 lg:px-3 lg:text-[15px]',
        active
            ? 'border-neutral-900 bg-neutral-900 font-semibold text-neutral-50 lg:border-neutral-950 lg:bg-transparent lg:text-neutral-950'
            : 'border-neutral-300 bg-white font-semibold text-neutral-950 lg:border-transparent lg:bg-transparent lg:font-normal',
    );
}

export function TabCount({ count }: { count: number }) {
    return (
        <span className="text-xs font-bold opacity-80 lg:grid lg:min-h-[21px] lg:min-w-[22px] lg:place-items-center lg:rounded-full lg:bg-neutral-100 lg:px-1.5 lg:opacity-100">
            {count}
        </span>
    );
}

/** The column names of a table. The cells set their own widths. */
export const thClass =
    'px-3 py-3 text-left text-[11px] leading-4 font-bold tracking-[0.14em] uppercase';

export function EmptyRow({ children }: { children: ReactNode }) {
    return <p className="px-4 py-6 text-sm text-quiet lg:px-5">{children}</p>;
}
