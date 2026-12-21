import { useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { Field, inputClass, StaffButton } from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

/** Asks for the reason before doing something that cannot be undone. */
export function ReasonDialog({
    trigger,
    title,
    description,
    label,
    confirm,
    action,
    onDone,
}: {
    trigger: ReactNode;
    title: string;
    description: string;
    label: string;
    confirm: string;
    action: { url: string; method: 'post' };
    onDone?: () => void;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '' });

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className="bg-white text-neutral-950 scheme-light">
                <DialogTitle className="font-display text-xl">
                    {title}
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    {description}
                </DialogDescription>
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
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <StaffButton
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Back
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
        </Dialog>
    );
}
