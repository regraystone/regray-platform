import { useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { LeaveDialog } from '@/components/staff/confirm-dialog';
import { Field, inputClass, StaffButton } from '@/components/staff/ui';
import {
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

/** Asks for the reason before doing something that cannot be undone. Opened by its trigger, or by `open`. */
export function ReasonDialog({
    trigger,
    title,
    description,
    label,
    confirm,
    action,
    onDone,
    back = 'Back',
    details,
    note,
    open: isOpen,
    onOpenChange,
    onCloseAutoFocus,
}: {
    trigger?: ReactNode;
    title: string;
    description: string;
    label: string;
    confirm: string;
    action: { url: string; method: 'post' };
    onDone?: () => void;
    back?: string;
    /** Above the reason, and under it. */
    details?: ReactNode;
    note?: ReactNode;
    open?: boolean;
    onOpenChange?: (open: boolean) => void;
    onCloseAutoFocus?: (event: Event) => void;
}) {
    const [opened, setOpened] = useState(false);
    const open = isOpen ?? opened;
    const form = useForm({ reason: '' });
    const setOpen = (next: boolean) => {
        if (!next) {
            form.resetAndClearErrors();
        }

        (onOpenChange ?? setOpened)(next);
    };

    return (
        <LeaveDialog open={open} onOpenChange={setOpen}>
            {trigger && <DialogTrigger asChild>{trigger}</DialogTrigger>}
            <DialogContent
                onCloseAutoFocus={onCloseAutoFocus}
                className="bg-white text-neutral-950 scheme-light"
            >
                <DialogTitle className="font-display text-xl">
                    {title}
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    {description}
                </DialogDescription>
                {details && <div className="text-sm">{details}</div>}
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        // The modal sits inside other forms in the React tree, and React passes submit up through portals.
                        event.stopPropagation();
                        form.submit(action, {
                            preserveScroll: true,
                            onSuccess: () => {
                                setOpen(false);
                                onDone?.();
                            },
                        });
                    }}
                    className="flex flex-col gap-4"
                >
                    <Field id="reason" label={label} error={form.errors.reason}>
                        <textarea
                            id="reason"
                            rows={3}
                            required
                            maxLength={1000}
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            aria-invalid={!!form.errors.reason}
                            className={inputClass}
                        />
                    </Field>
                    {note}
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <StaffButton
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            {back}
                        </StaffButton>
                        <StaffButton
                            type="submit"
                            variant="danger"
                            disabled={form.processing}
                            className={cn(
                                form.processing && 'pointer-events-none',
                            )}
                        >
                            {confirm}
                        </StaffButton>
                    </div>
                </form>
            </DialogContent>
        </LeaveDialog>
    );
}
