import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Details } from '@/components/staff/details';
import { FileField } from '@/components/staff/file-field';
import { FileLinks } from '@/components/staff/file-links';
import {
    Badge,
    dialogClass,
    dialogTitleClass,
    Field,
    inputClass,
    StaffButton,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { show } from '@/routes/accounting/inquiries';
import { attach, correct } from '@/routes/accounting/payments';
import type { PaymentRow } from '@/types/payments';

/** One payment, with its receipt and BIR invoice. */
export function PaymentCard({
    payment,
    today,
    named = false,
    readOnly = false,
}: {
    payment: PaymentRow;
    today: string;
    /** Says whose it is, outside the inquiry's own page. */
    named?: boolean;
    /** For who only reads it. */
    readOnly?: boolean;
}) {
    const files = [payment.receipt, payment.invoice].filter(
        (file) => file !== null,
    );

    return (
        <article className="flex min-w-0 flex-col gap-4 rounded-md border border-neutral-200 p-4 lg:p-5">
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <h3 className="font-sans font-semibold">
                        {named ? (
                            <Link
                                href={show(payment.reference)}
                                className="hover:underline"
                            >
                                {payment.reference}, {payment.client}
                            </Link>
                        ) : (
                            payment.for
                        )}
                    </h3>
                    <p className="text-[13px] text-quiet">
                        {[
                            named && payment.for,
                            payment.is_correction &&
                                'corrects an earlier entry',
                        ]
                            .filter(Boolean)
                            .join(', ')}
                    </p>
                </div>
                <div className="flex shrink-0 flex-col items-end gap-1.5">
                    <p
                        className={cn(
                            'font-semibold',
                            payment.state.label === 'Corrected' &&
                                'text-quiet line-through',
                        )}
                    >
                        {payment.amount}
                    </p>
                    <Badge {...payment.state} />
                </div>
            </div>
            <Details
                rows={[
                    ['Paid with', payment.how],
                    ['Number', payment.number],
                    ['Received', payment.received],
                    ['Confirmed', payment.confirmed],
                    [
                        'BIR invoice',
                        payment.needs_invoice ? 'Not attached' : null,
                    ],
                ]}
            />
            {files.length > 0 && <FileLinks files={files} />}
            {!readOnly && (payment.needs_invoice || payment.can_correct) && (
                <div className="flex flex-wrap items-start gap-2">
                    {payment.needs_invoice && (
                        <AttachInvoice payment={payment} />
                    )}
                    {payment.can_correct && (
                        <CorrectDialog payment={payment} today={today} />
                    )}
                </div>
            )}
        </article>
    );
}

/** Sends the BIR invoice as soon as it is picked. */
function AttachInvoice({ payment }: { payment: PaymentRow }) {
    const form = useForm<{ kind: string; file: File | null }>({
        kind: 'invoice',
        file: null,
    });

    return (
        <FileField
            label={form.processing ? 'Attaching' : 'Attach BIR invoice'}
            file={null}
            disabled={form.processing}
            error={form.errors.file}
            onChange={(file) => {
                form.transform((data) => ({ ...data, file }));
                form.submit(attach(payment.id), { preserveScroll: true });
            }}
            className="flex-1"
        />
    );
}

function CorrectDialog({
    payment,
    today,
}: {
    payment: PaymentRow;
    today: string;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm<{
        amount: string;
        reference_number: string;
        received_on: string;
        reason: string;
        receipt: File | null;
    }>({ ...payment.fields, reason: '', receipt: null });
    const { data, setData, errors } = form;
    const id = (field: string) => `correct-${payment.id}-${field}`;

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                form.reset();
                form.clearErrors();
            }}
        >
            <DialogTrigger asChild>
                <StaffButton variant="outline" size="tap">
                    Correct
                </StaffButton>
            </DialogTrigger>
            <DialogContent className={dialogClass}>
                <DialogTitle className={dialogTitleClass}>
                    Correct this payment
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    This adds a new entry. The old one stays in the history.
                </DialogDescription>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(correct(payment.id), {
                            preserveScroll: true,
                            onSuccess: () => setOpen(false),
                        });
                    }}
                    className="flex flex-col gap-4"
                >
                    <Field
                        id={id('amount')}
                        label="Amount received (₱)"
                        error={errors.amount}
                        hint="Write 0 if nothing was received, such as a check that bounced."
                    >
                        <input
                            id={id('amount')}
                            type="number"
                            inputMode="decimal"
                            step="0.01"
                            min="0"
                            required
                            value={data.amount}
                            onChange={(event) =>
                                setData('amount', event.target.value)
                            }
                            aria-invalid={!!errors.amount}
                            className={inputClass}
                        />
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id={id('number')}
                            label="Reference number"
                            error={errors.reference_number}
                        >
                            <input
                                id={id('number')}
                                required
                                maxLength={100}
                                value={data.reference_number}
                                onChange={(event) =>
                                    setData(
                                        'reference_number',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={!!errors.reference_number}
                                className={inputClass}
                            />
                        </Field>
                        <Field
                            id={id('received')}
                            label="Date received"
                            error={errors.received_on}
                        >
                            <input
                                id={id('received')}
                                type="date"
                                required
                                max={today}
                                value={data.received_on}
                                onChange={(event) =>
                                    setData('received_on', event.target.value)
                                }
                                aria-invalid={!!errors.received_on}
                                className={inputClass}
                            />
                        </Field>
                    </div>
                    <Field
                        id={id('reason')}
                        label="What was wrong?"
                        error={errors.reason}
                    >
                        <textarea
                            id={id('reason')}
                            rows={3}
                            required
                            maxLength={1000}
                            value={data.reason}
                            onChange={(event) =>
                                setData('reason', event.target.value)
                            }
                            aria-invalid={!!errors.reason}
                            className={inputClass}
                        />
                    </Field>
                    <FileField
                        label="Attach a new receipt"
                        file={data.receipt}
                        error={errors.receipt}
                        onChange={(file) => setData('receipt', file)}
                    />
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <StaffButton
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Back
                        </StaffButton>
                        <StaffButton type="submit" disabled={form.processing}>
                            Save the correction
                        </StaffButton>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
