import { useEffect, useRef, useState } from 'react';
import type { ReactNode, SyntheticEvent } from 'react';
import {
    dialogClass,
    dialogTitleClass,
    StaffButton,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

/**
 * Asks before a change, when no reason is needed. The red outline takes
 * something away or cannot be undone. The black button, `solid`, can be changed
 * back, or offers what works instead of something that cannot be done.
 */
export function ConfirmDialog({
    open,
    title,
    description,
    confirm,
    cancel = 'Cancel',
    tone = 'danger',
    onConfirm,
    onClose,
}: {
    open: boolean;
    title: string;
    description: ReactNode;
    confirm: string;
    cancel?: string;
    tone?: 'danger' | 'solid';
    onConfirm: () => void;
    onClose: () => void;
}) {
    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent className={cn(dialogClass, 'sm:max-w-[432px]')}>
                <DialogTitle className={dialogTitleClass}>{title}</DialogTitle>
                <DialogDescription className="text-sm text-neutral-950">
                    {description}
                </DialogDescription>
                <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    {/* A window that only says something has one button. */}
                    {confirm !== 'Close' && (
                        <StaffButton variant="outline" onClick={onClose}>
                            {cancel}
                        </StaffButton>
                    )}
                    <StaffButton variant={tone} onClick={onConfirm}>
                        {confirm}
                    </StaffButton>
                </div>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Asks before a window with something typed in it closes. `onChange` goes on its
 * form, and every way out calls `leave`. Saving closes the window itself, so it
 * never asks.
 * shortcut: only fields count, not a file taken off with a button; call onChange there when that is missed.
 */
export function useLeaveCheck(open: boolean, onLeave: () => void) {
    const changed = useRef(false);
    const [asking, setAsking] = useState(false);

    useEffect(() => {
        if (!open) {
            changed.current = false;
        }
    }, [open]);

    return {
        onChange: (event: SyntheticEvent) => {
            // React also passes it to the window that opened this one, where nothing was typed.
            event.stopPropagation();
            changed.current = true;
        },
        /** What was typed is saved, and the window stays open. */
        saved: () => {
            changed.current = false;
        },
        leave: () => (changed.current ? setAsking(true) : onLeave()),
        dialog: (
            <ConfirmDialog
                open={asking}
                title="Leave without saving?"
                description="What you typed in this window is lost."
                cancel="Keep editing"
                confirm="Leave"
                onClose={() => setAsking(false)}
                onConfirm={() => {
                    changed.current = false;
                    setAsking(false);
                    onLeave();
                }}
            />
        ),
    };
}

/**
 * A Dialog with a form. Escape, the cross and a press beside it ask first when
 * something was typed. Its own buttons and a save close it at once.
 */
export function LeaveDialog({
    open = false,
    onOpenChange,
    children,
}: {
    open?: boolean;
    onOpenChange: (open: boolean) => void;
    children: ReactNode;
}) {
    const check = useLeaveCheck(open, () => onOpenChange(false));

    return (
        <>
            <Dialog
                open={open}
                onOpenChange={(next) =>
                    next ? onOpenChange(true) : check.leave()
                }
            >
                {/* React passes changes up from the window, wherever it is on the page. */}
                <div className="contents" onChange={check.onChange}>
                    {children}
                </div>
            </Dialog>
            {check.dialog}
        </>
    );
}
