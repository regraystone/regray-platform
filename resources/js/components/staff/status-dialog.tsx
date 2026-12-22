import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Field, inputClass, StaffButton } from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { status } from '@/routes/sales/inquiries';

export type StatusAction = {
    action: string;
    label: string;
    note: string;
    /** The question to answer first, when it needs a reason. */
    reason: string | null;
    /** Why it cannot be picked yet. */
    blocked: string | null;
    /** How much the client gets back, for a refund. */
    amount: { most: string; paid: string } | null;
};

/** What the button says when it does more than change the status. */
const submits: Record<string, string> = {
    cancel: 'Cancel the inquiry',
    refund: 'Send to the owner',
};

/** The statuses Sales can set now. */
export function StatusDialog({
    reference,
    actions,
    trigger,
}: {
    reference: string;
    actions: StatusAction[];
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ action: '', reason: '', amount: '' });
    const picked = actions.find((row) => row.action === form.data.action);

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                form.reset();
                form.clearErrors();
            }}
        >
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto bg-white text-neutral-950 scheme-light">
                <DialogTitle className="font-display text-xl">
                    Update the status
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    The system sets the other statuses when a step is finished,
                    such as when the owner approves a quotation.
                </DialogDescription>
                {actions.length === 0 ? (
                    <p>There is no status for you to set at this step.</p>
                ) : (
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.submit(status(reference), {
                                preserveScroll: true,
                                onSuccess: () => setOpen(false),
                            });
                        }}
                        className="flex flex-col gap-4"
                    >
                        <fieldset className="flex flex-col gap-2">
                            <legend className="sr-only">New status</legend>
                            {actions.map((row) => (
                                <label
                                    key={row.action}
                                    className={cn(
                                        'flex cursor-pointer gap-3 rounded-md border border-neutral-300 p-3.5 has-checked:border-neutral-950 has-checked:ring-1 has-checked:ring-neutral-950 has-focus-visible:ring-2 has-focus-visible:ring-neutral-950',
                                        row.blocked &&
                                            'cursor-not-allowed bg-neutral-50',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name="action"
                                        value={row.action}
                                        disabled={row.blocked !== null}
                                        checked={
                                            form.data.action === row.action
                                        }
                                        onChange={() =>
                                            form.setData({
                                                action: row.action,
                                                reason: '',
                                                amount: '',
                                            })
                                        }
                                        className="mt-0.5 size-5 shrink-0 accent-neutral-900"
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
                        </fieldset>
                        {picked?.amount && (
                            <Field
                                id="status-amount"
                                label="Refund to propose (₱)"
                                error={form.errors.amount}
                                hint={`The client paid ${picked.amount.paid}. Take off the cost of work done. Write 0 when nothing goes back.`}
                            >
                                <input
                                    id="status-amount"
                                    type="number"
                                    inputMode="decimal"
                                    step="0.01"
                                    min="0"
                                    max={picked.amount.most}
                                    required
                                    value={form.data.amount}
                                    onChange={(event) =>
                                        form.setData(
                                            'amount',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={!!form.errors.amount}
                                    className={inputClass}
                                />
                            </Field>
                        )}
                        {picked?.reason && (
                            <Field
                                id="status-reason"
                                label={picked.reason}
                                error={form.errors.reason}
                            >
                                <textarea
                                    id="status-reason"
                                    rows={3}
                                    required
                                    maxLength={1000}
                                    value={form.data.reason}
                                    onChange={(event) =>
                                        form.setData(
                                            'reason',
                                            event.target.value,
                                        )
                                    }
                                    className={inputClass}
                                />
                            </Field>
                        )}
                        <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                            <StaffButton
                                variant="outline"
                                onClick={() => setOpen(false)}
                            >
                                Back
                            </StaffButton>
                            <StaffButton
                                type="submit"
                                variant={
                                    picked?.action === 'cancel'
                                        ? 'danger'
                                        : 'solid'
                                }
                                disabled={!picked || form.processing}
                            >
                                {(picked && submits[picked.action]) ??
                                    'Update status'}
                            </StaffButton>
                        </div>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}
