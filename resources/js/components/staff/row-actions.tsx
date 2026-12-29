import { EllipsisVertical, Eye } from 'lucide-react';
import type { ComponentProps, ReactNode, Ref } from 'react';
import { statusTitleClass } from '@/components/staff/status-dialog';
import {
    captionClass,
    dialogClass,
    stickyBottom,
    stickyTop,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';

/** The eye and the three dots of a row. */
export const iconButton =
    'grid size-11 shrink-0 cursor-pointer place-items-center rounded-md outline-none hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-950 disabled:cursor-default disabled:opacity-30';

/** The eye that opens a row in a window. A row with its own page uses a link instead. */
export function ViewButton({
    name,
    ...props
}: ComponentProps<'button'> & { name: string }) {
    return (
        <button
            type="button"
            aria-label={`View ${name}`}
            className={iconButton}
            {...props}
        >
            <Eye aria-hidden={true} className="size-4" />
        </button>
    );
}

/** The three dots of a row. They hold what can be done with it, not another way to view it. */
export function RowMenu({
    name,
    ref,
    children,
}: {
    name: string;
    /** To give the dots the focus back when a window of the menu closes. */
    ref?: Ref<HTMLButtonElement>;
    children: ReactNode;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                ref={ref}
                aria-label={`More actions for ${name}`}
                className={cn(iconButton, 'data-[state=open]:bg-neutral-100')}
            >
                <EllipsisVertical aria-hidden={true} className="size-4" />
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                className="w-60 border-neutral-200 bg-white text-neutral-950 scheme-light [&_[role=menuitem]]:min-h-11 [&_[role=menuitem]]:cursor-pointer [&_[role=menuitem]]:gap-2.5 [&_[role=menuitem]]:px-3 [&_[role=menuitem]_svg]:text-current!"
            >
                {children}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/** Holds the place of the dots on a row without any, so the eyes stay in line. */
export function NoMenu() {
    return <span aria-hidden={true} className="size-11 max-lg:hidden" />;
}

/** The red text of a menu item that cancels something. */
export const dangerItem = 'text-red-700 focus:text-red-700';

/** Shows everything about a row that has too little for a page of its own. */
export function ViewDialog({
    open,
    onOpenChange,
    title,
    badge,
    description,
    footer,
    children,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    badge: ReactNode;
    description: string;
    footer: ReactNode;
    children: ReactNode;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                className={cn(
                    dialogClass,
                    'grid-cols-[minmax(0,1fr)] gap-[18px] text-sm sm:max-w-[600px]',
                )}
            >
                <div className={stickyTop}>
                    <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1 pr-9">
                        <DialogTitle className={cn(statusTitleClass, 'pr-0')}>
                            {title}
                        </DialogTitle>
                        {badge}
                    </div>
                    <DialogDescription className="mt-1 text-quiet">
                        {description}
                    </DialogDescription>
                </div>
                {children}
                <div
                    className={cn(
                        stickyBottom,
                        'flex flex-col-reverse gap-2 border-t border-neutral-200 pt-[18px] sm:flex-row sm:flex-wrap sm:justify-end',
                    )}
                >
                    {footer}
                </div>
            </DialogContent>
        </Dialog>
    );
}

export function ViewSection({
    title,
    aside,
    children,
}: {
    title: string;
    aside?: string;
    children: ReactNode;
}) {
    return (
        <section className="flex flex-col gap-2 border-t border-neutral-200 pt-[18px]">
            <div className="flex items-baseline justify-between gap-3">
                <h3 className={captionClass}>{title}</h3>
                {aside && (
                    <span className="text-[13px] text-quiet">{aside}</span>
                )}
            </div>
            {children}
        </section>
    );
}

/** One thing in a section, in its own box. */
export function ViewItem({
    title,
    text,
    children,
}: {
    title: ReactNode;
    text?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <div className="flex items-center gap-3 rounded-md border border-neutral-200 px-3.5 py-2.5">
            <div className="min-w-0 flex-1">
                <p className="font-semibold break-words">{title}</p>
                {text && (
                    <p className="text-[13px] break-words text-quiet">{text}</p>
                )}
            </div>
            {children}
        </div>
    );
}
