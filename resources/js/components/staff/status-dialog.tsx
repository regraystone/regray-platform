import { useForm } from '@inertiajs/react';
import { LeaveDialog } from '@/components/staff/confirm-dialog';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import type { ReactNode } from 'react';
import {
    Badge,
    captionClass,
    dialogClass,
    FieldError,
    inputClass,
    StaffButton,
} from '@/components/staff/ui';
import {
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { status } from '@/routes/sales/inquiries';
import type { StatusUpdate } from '@/types/sales';

export const statusTitleClass =
    'pr-9 font-display text-[22px] leading-[1.3] font-bold tracking-[-0.03em]';

const MAX_NOTE = 500;

const footerClass =
    'flex flex-col-reverse gap-2 border-t border-neutral-200 pt-5 sm:flex-row sm:justify-end';

/** The status of an inquiry, and where Sales can move it now. */
export function StatusDialog({
    reference,
    client,
    update,
    open,
    onOpenChange,
    trigger,
    onCloseAutoFocus,
}: {
    reference: string;
    client: string;
    update: StatusUpdate;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    trigger?: ReactNode;
    onCloseAutoFocus?: (event: Event) => void;
}) {
    const close = () => onOpenChange(false);

    return (
        <LeaveDialog open={open} onOpenChange={onOpenChange}>
            {trigger && <DialogTrigger asChild>{trigger}</DialogTrigger>}
            <DialogContent
                onCloseAutoFocus={onCloseAutoFocus}
                className={cn(
                    dialogClass,
                    'grid-cols-[minmax(0,1fr)] gap-5 text-sm sm:max-w-[640px]',
                )}
            >
                <div>
                    <DialogTitle className={statusTitleClass}>
                        Update status
                    </DialogTitle>
                    <DialogDescription className="mt-1 text-neutral-950">
                        {reference}, {client}
                    </DialogDescription>
                </div>
                <div>
                    <p className={cn(captionClass, 'mb-2')}>Current status</p>
                    <p className="flex flex-wrap gap-1.5">
                        {update.badges.map((badge) => (
                            <Badge key={badge.label} {...badge} />
                        ))}
                    </p>
                </div>
                {update.actions.length === 0 ? (
                    <>
                        <p className="rounded-md bg-neutral-100 px-4 py-3">
                            <strong>
                                There is no status for you to set at this step.
                            </strong>{' '}
                            {update.why}
                        </p>
                        <div className={footerClass}>
                            <StaffButton variant="outline" onClick={close}>
                                Close
                            </StaffButton>
                        </div>
                    </>
                ) : (
                    <StatusForm
                        reference={reference}
                        actions={update.actions}
                        onClose={close}
                    />
                )}
            </DialogContent>
        </LeaveDialog>
    );
}

function StatusForm({
    reference,
    actions,
    onClose,
}: {
    reference: string;
    actions: StatusUpdate['actions'];
    onClose: () => void;
}) {
    const form = useForm({ action: '', reason: '', amount: '' });
    const picked = actions.find((row) => row.action === form.data.action);
    const isCancelling = picked?.action === 'cancel';
    const isReady =
        picked !== undefined &&
        (picked.reason === null || form.data.reason.trim() !== '') &&
        (picked.amount === null || form.data.amount !== '');

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(status(reference), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(onClose),
                });
            }}
            className="flex flex-col gap-5"
        >
            <fieldset className="min-w-0">
                <legend className={cn(captionClass, 'mb-2')}>Move to</legend>
                <div className="grid grid-cols-[repeat(auto-fit,minmax(min(220px,100%),1fr))] gap-2.5">
                    {actions.map((row) => (
                        <label
                            key={row.action}
                            className={cn(
                                'flex min-h-11 gap-3 rounded-md border-2 border-neutral-200 px-3.5 py-3 has-checked:border-neutral-900 has-focus-visible:ring-2 has-focus-visible:ring-neutral-950 has-focus-visible:ring-offset-2',
                                row.blocked
                                    ? 'cursor-not-allowed bg-neutral-50 text-quiet'
                                    : 'cursor-pointer',
                            )}
                        >
                            <input
                                type="radio"
                                name="action"
                                value={row.action}
                                disabled={row.blocked !== null}
                                checked={form.data.action === row.action}
                                onChange={() =>
                                    form.setData({
                                        action: row.action,
                                        reason: '',
                                        amount: '',
                                    })
                                }
                                className="mt-px size-5 shrink-0 accent-neutral-900"
                            />
                            <span>
                                <span className="block font-semibold">
                                    {row.label}
                                </span>
                                <span className="block text-[13px] text-quiet">
                                    {row.blocked ?? row.note}
                                </span>
                            </span>
                        </label>
                    ))}
                </div>
                <FieldError message={form.errors.action} />
            </fieldset>
            {picked?.amount && (
                <div className="border-t border-neutral-200 pt-5">
                    <label htmlFor="status-amount" className={captionClass}>
                        Refund to propose (₱)
                    </label>
                    <p id="status-amount-hint" className="mt-0.5 mb-2">
                        The client paid {picked.amount.paid}. Take off the cost
                        of work done. Write 0 when nothing goes back.
                    </p>
                    <input
                        id="status-amount"
                        type="number"
                        inputMode="decimal"
                        step="0.01"
                        min="0"
                        max={picked.amount.most}
                        required
                        aria-describedby="status-amount-hint"
                        aria-invalid={!!form.errors.amount}
                        value={form.data.amount}
                        onChange={(event) =>
                            form.setData('amount', event.target.value)
                        }
                        className={cn(inputClass, 'sm:max-w-[240px]')}
                    />
                    <FieldError message={form.errors.amount} />
                </div>
            )}
            <div className="border-t border-neutral-200 pt-5">
                <label htmlFor="status-note" className={captionClass}>
                    Note
                </label>
                <p id="status-note-hint" className="mt-0.5 mb-2">
                    {picked
                        ? (picked.reason ??
                          'Optional. Add anything the team should know.')
                        : 'Choose where it moves to first.'}
                </p>
                <textarea
                    id="status-note"
                    rows={4}
                    maxLength={MAX_NOTE}
                    required={!!picked?.reason}
                    aria-describedby="status-note-hint"
                    aria-invalid={!!form.errors.reason}
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                    className={cn(inputClass, 'resize-none')}
                />
                <p className="mt-1.5 text-[13px] text-quiet">
                    {form.data.reason.length} / {MAX_NOTE} characters
                </p>
                <FieldError message={form.errors.reason} />
            </div>
            <div className={footerClass}>
                <StaffButton variant="outline" onClick={onClose}>
                    Back
                </StaffButton>
                <StaffButton
                    type="submit"
                    disabled={!isReady || form.processing}
                    className={cn(
                        isCancelling &&
                            'border-red-700 bg-red-700 hover:bg-red-800',
                    )}
                >
                    {isCancelling
                        ? 'Cancel the inquiry'
                        : picked?.action === 'refund'
                          ? 'Send to the owner'
                          : 'Confirm update'}
                </StaffButton>
            </div>
        </form>
    );
}
