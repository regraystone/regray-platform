import { useForm } from '@inertiajs/react';
import { LeaveDialog } from '@/components/staff/confirm-dialog';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { FileText } from 'lucide-react';
import type { ReactNode } from 'react';
import { FileField } from '@/components/staff/file-field';
import { statusTitleClass } from '@/components/staff/status-dialog';
import {
    Badge,
    captionClass,
    dialogClass,
    Field,
    FieldError,
    inputClass,
    StaffButton,
    stickyBottom,
    stickyTop,
} from '@/components/staff/ui';
import {
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useUploadLimits } from '@/hooks/use-upload-limits';
import { cn } from '@/lib/utils';
import { ask, store } from '@/routes/accounting/payments';
import type { Option, StatusBadge } from '@/types/marketing';
import type { Due } from '@/types/payments';

const footerClass = cn(
    stickyBottom,
    'flex flex-col-reverse gap-2 border-t border-neutral-200 pt-5 sm:flex-row sm:justify-end',
);

const optionClass =
    'flex min-h-11 gap-3 rounded-md border-2 border-neutral-200 px-3.5 py-3 has-checked:border-neutral-900 has-focus-visible:ring-2 has-focus-visible:ring-neutral-950 has-focus-visible:ring-offset-2';

/**
 * Accounting moves the payment status here, the way Sales updates the
 * inquiry status: send the next step's billing statement, or record what the
 * client paid on the open one.
 */
export function UpdatePaymentDialog({
    reference,
    client,
    status,
    due,
    methods,
    today,
    open,
    onOpenChange,
    trigger,
    onCloseAutoFocus,
}: {
    reference: string;
    client: string;
    status: StatusBadge | null;
    due: Due;
    methods: Option[];
    today: string;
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
                <div className={stickyTop}>
                    <DialogTitle className={statusTitleClass}>
                        Update payment
                    </DialogTitle>
                    <DialogDescription className="mt-1 text-neutral-950">
                        {reference}, {client}
                    </DialogDescription>
                </div>
                <div>
                    <p className={cn(captionClass, 'mb-2')}>
                        Current payment status
                    </p>
                    <p className="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                        {status ? (
                            <Badge {...status} />
                        ) : (
                            <span className="text-quiet">Not billed yet</span>
                        )}
                        {due.request && (
                            <span className="text-[13px] text-quiet">
                                Step {due.step.position} of {due.step.count},{' '}
                                {due.step.name}, billed {due.billed}
                            </span>
                        )}
                    </p>
                </div>
                {due.request ? (
                    <PaidForm
                        due={due}
                        request={due.request}
                        methods={methods}
                        today={today}
                        onClose={close}
                    />
                ) : (
                    <BillForm
                        reference={reference}
                        client={client}
                        due={due}
                        onClose={close}
                    />
                )}
            </DialogContent>
        </LeaveDialog>
    );
}

/** Sends the billing statement for the next step. */
function BillForm({
    reference,
    client,
    due,
    onClose,
}: {
    reference: string;
    client: string;
    due: Due;
    onClose: () => void;
}) {
    const limits = useUploadLimits();
    const form = useForm<{ statement: File | null }>({ statement: null });
    const { step } = due;

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(ask(reference), {
                    preserveScroll: true,
                    forceFormData: true,
                    onSuccess: unlessBlocked(onClose),
                });
            }}
            className="flex flex-col gap-5"
        >
            <fieldset className="min-w-0">
                <legend className={cn(captionClass, 'mb-2')}>Move to</legend>
                <div className="grid grid-cols-[repeat(auto-fit,minmax(min(170px,100%),1fr))] gap-2.5">
                    <MoveTo
                        label="Awaiting payment"
                        note="Send the next bill"
                        checked
                    />
                    <MoveTo label="Partially paid" note="Send a bill first" />
                    <MoveTo label="Fully paid" note="Send a bill first" />
                </div>
            </fieldset>
            <div className="flex flex-col gap-4 border-t border-neutral-200 pt-5">
                <Rows
                    rows={[
                        [
                            'Step to bill',
                            `${step.position} of ${step.count}, ${step.name}${step.share && step.share !== 'What is left' ? ` (${step.share})` : ''}`,
                        ],
                        ['Amount billed', due.amount],
                        ['Or everything left', due.everything],
                    ]}
                />
                <div>
                    <p className={cn(captionClass, 'mb-2')}>
                        Billing statement
                    </p>
                    {form.data.statement ? (
                        <FileField
                            label="Use my own file"
                            file={form.data.statement}
                            onChange={(statement) =>
                                form.setData('statement', statement)
                            }
                            error={form.errors.statement}
                        />
                    ) : (
                        <div className="flex flex-wrap items-center gap-3 rounded-md border border-neutral-200 p-3">
                            <FileText
                                aria-hidden={true}
                                className="size-5 shrink-0"
                            />
                            <span className="min-w-0 flex-1">
                                <b className="block">
                                    Billing-{reference}-{step.position}.pdf
                                </b>
                                <span className="text-[13px] text-quiet">
                                    Made by the system from this step
                                </span>
                            </span>
                            <FileField
                                label="Use my own file"
                                file={null}
                                onChange={(statement) =>
                                    form.setData('statement', statement)
                                }
                                error={form.errors.statement}
                            />
                        </div>
                    )}
                    <p className="mt-1.5 text-[13px] text-quiet">
                        PDF, JPG or PNG, up to {limits.file_mb} MB. Your file
                        replaces the one made by the system.
                    </p>
                </div>
                <p>
                    {client} gets the bill in the chat and by email, and can pay
                    online or in person. The payment status moves to Awaiting
                    payment.
                </p>
            </div>
            <div className={footerClass}>
                <StaffButton variant="outline" onClick={onClose}>
                    Cancel
                </StaffButton>
                <StaffButton type="submit" disabled={form.processing}>
                    Send billing statement
                </StaffButton>
            </div>
        </form>
    );
}

/** Records what the client paid on the open billing statement. */
function PaidForm({
    due,
    request,
    methods,
    today,
    onClose,
}: {
    due: Due;
    request: NonNullable<Due['request']>;
    methods: Option[];
    today: string;
    onClose: () => void;
}) {
    const isLastAmount = request.amount === request.everything;
    const form = useForm<{
        amount: string;
        method: string;
        reference_number: string;
        received_on: string;
        invoice: File | null;
        receipt: File | null;
    }>({
        amount: request.amount,
        method: methods[0]?.value ?? '',
        reference_number: '',
        received_on: today,
        invoice: null,
        receipt: null,
    });
    const isAll = isLastAmount || form.data.amount === request.everything;
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(store(request.id), {
                    preserveScroll: true,
                    forceFormData: true,
                    onSuccess: unlessBlocked(onClose),
                });
            }}
            className="flex flex-col gap-5"
        >
            <fieldset className="min-w-0">
                <legend className={cn(captionClass, 'mb-2')}>Move to</legend>
                <div className="grid grid-cols-[repeat(auto-fit,minmax(min(220px,100%),1fr))] gap-2.5">
                    {!isLastAmount && (
                        <MoveTo
                            label="Partially paid"
                            note={`Paid the bill, ${due.amount}`}
                            checked={!isAll}
                            onChange={() =>
                                form.setData('amount', request.amount)
                            }
                        />
                    )}
                    <MoveTo
                        label="Fully paid"
                        note={`Paid everything left, ${due.everything}`}
                        checked={isAll}
                        onChange={() =>
                            form.setData('amount', request.everything)
                        }
                    />
                </div>
            </fieldset>
            <div className="grid gap-4 border-t border-neutral-200 pt-5 sm:grid-cols-2">
                <Field
                    id="paid-amount"
                    label="Amount paid (₱)"
                    hint="The billed amount. It is counted toward the total."
                    error={errors.amount}
                >
                    <input
                        id="paid-amount"
                        value={Number(form.data.amount).toLocaleString(
                            'en-US',
                            {
                                minimumFractionDigits: 2,
                            },
                        )}
                        readOnly
                        className={cn(inputClass, 'bg-neutral-50')}
                    />
                </Field>
                <Field id="paid-method" label="Paid with" error={errors.method}>
                    <select
                        id="paid-method"
                        value={form.data.method}
                        onChange={(event) =>
                            form.setData('method', event.target.value)
                        }
                        className={inputClass}
                    >
                        {methods.map((method) => (
                            <option key={method.value} value={method.value}>
                                {method.label}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field
                    id="paid-reference"
                    label="Reference number"
                    hint="OR, bank reference or check number"
                    error={errors.reference_number}
                >
                    <input
                        id="paid-reference"
                        required
                        maxLength={100}
                        value={form.data.reference_number}
                        onChange={(event) =>
                            form.setData('reference_number', event.target.value)
                        }
                        aria-invalid={!!errors.reference_number}
                        className={inputClass}
                    />
                </Field>
                <Field
                    id="paid-received"
                    label="Date received"
                    error={errors.received_on}
                >
                    <input
                        id="paid-received"
                        type="date"
                        required
                        max={today}
                        value={form.data.received_on}
                        onChange={(event) =>
                            form.setData('received_on', event.target.value)
                        }
                        aria-invalid={!!errors.received_on}
                        className={inputClass}
                    />
                </Field>
                <div className="flex flex-col gap-1.5">
                    <span className={captionClass}>Invoice</span>
                    <FileField
                        label="Attach invoice"
                        file={form.data.invoice}
                        onChange={(invoice) => form.setData('invoice', invoice)}
                        error={errors.invoice}
                    />
                    <span className="text-[13px] text-quiet">
                        Required for every payment.
                    </span>
                </div>
                <div className="flex flex-col gap-1.5">
                    <span className={captionClass}>
                        Receipt{' '}
                        <span className="font-normal tracking-normal normal-case">
                            (optional)
                        </span>
                    </span>
                    <FileField
                        label="Attach"
                        file={form.data.receipt}
                        onChange={(receipt) => form.setData('receipt', receipt)}
                        error={errors.receipt}
                    />
                    <span className="text-[13px] text-quiet">
                        Deposit slip, OR or a photo of the check
                    </span>
                </div>
            </div>
            {!isAll && due.after && <p>{due.after}</p>}
            <FieldError message={errors.payment} />
            <div className={footerClass}>
                <StaffButton variant="outline" onClick={onClose}>
                    Cancel
                </StaffButton>
                <StaffButton
                    type="submit"
                    disabled={form.processing || !form.data.invoice}
                >
                    Update to {isAll ? 'Fully paid' : 'Partially paid'}
                </StaffButton>
            </div>
        </form>
    );
}

function MoveTo({
    label,
    note,
    checked = false,
    onChange,
}: {
    label: string;
    note: string;
    checked?: boolean;
    onChange?: () => void;
}) {
    const isDisabled = !onChange && !checked;

    return (
        <label
            className={cn(
                optionClass,
                isDisabled
                    ? 'cursor-not-allowed bg-neutral-50 text-quiet'
                    : 'cursor-pointer',
            )}
        >
            <input
                type="radio"
                name="move-to"
                checked={checked}
                disabled={isDisabled}
                onChange={() => onChange?.()}
                className="mt-px size-5 shrink-0 accent-neutral-900"
            />
            <span>
                <span className="block font-semibold">{label}</span>
                <span className="block text-[13px] text-quiet">{note}</span>
            </span>
        </label>
    );
}

function Rows({ rows }: { rows: [string, string][] }) {
    return (
        <dl className="flex flex-col">
            {rows.map(([label, value]) => (
                <div
                    key={label}
                    className="flex justify-between gap-3 border-b border-dashed border-neutral-200 py-2 last:border-b-0"
                >
                    <dt className="text-quiet">{label}</dt>
                    <dd className="text-right font-semibold">{value}</dd>
                </div>
            ))}
        </dl>
    );
}
