import { useForm } from '@inertiajs/react';
import { Check, Hourglass } from 'lucide-react';
import { useRef } from 'react';
import { FileField } from '@/components/staff/file-field';
import { Select } from '@/components/staff/select';
import {
    Field,
    FieldError,
    inputClass,
    labelClass,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { clear, store } from '@/routes/accounting/payments';
import type { Option } from '@/types/marketing';
import type { Due } from '@/types/payments';

const numbers: Record<string, string> = {
    cash: 'Receipt number',
    check: 'Check number',
};

/**
 * Records what a client paid in person, or confirms their check. Its key says
 * what it is about, so it starts empty for another one.
 */
export function RecordPayment({
    due,
    methods,
    today,
}: {
    due: Due;
    methods: Option[];
    today: string;
}) {
    if (due.check) {
        return (
            <ClearCheck
                key={`check-${due.check.id}`}
                check={due.check}
                today={today}
            />
        );
    }

    return due.request ? (
        <PaymentForm
            key={`request-${due.request.id}`}
            request={due.request}
            methods={methods}
            today={today}
        />
    ) : (
        <p className="text-quiet">
            Send the payment request first, then record what the client pays.
        </p>
    );
}

function PaymentForm({
    request,
    methods,
    today,
}: {
    request: NonNullable<Due['request']>;
    methods: Option[];
    today: string;
}) {
    const cleared = useRef<HTMLInputElement>(null);
    const form = useForm<{
        method: string;
        amount: string;
        reference_number: string;
        received_on: string;
        cleared_on: string;
        receipt: File | null;
        invoice: File | null;
    }>({
        method: methods[0]?.value ?? '',
        amount: request.amounts[0]?.value ?? '',
        reference_number: '',
        received_on: today,
        cleared_on: '',
        receipt: null,
        invoice: null,
    });
    const { data, setData, errors } = form;
    const isCheck = data.method === 'check';

    const send = (isCleared: boolean) => {
        if (isCheck && isCleared && !data.cleared_on) {
            form.setError('cleared_on', 'Choose the day the bank cleared it.');
            cleared.current?.focus();

            return;
        }

        form.transform((values) => ({
            ...values,
            cleared_on: isCleared ? values.cleared_on : '',
        }));
        form.submit(store(request.id), { preserveScroll: true });
    };

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                const { submitter } = event.nativeEvent as SubmitEvent;
                send(submitter?.getAttribute('value') === 'cleared');
            }}
            className="flex flex-col gap-5"
        >
            <fieldset>
                <legend className={cn(labelClass, 'mb-1.5 lg:sr-only')}>
                    Paid with
                </legend>
                <div className="flex gap-2">
                    {methods.map((method) => (
                        <label
                            key={method.value}
                            className={staffButton({
                                variant:
                                    data.method === method.value
                                        ? 'solid'
                                        : 'outline',
                                size: 'tap',
                                className:
                                    'has-focus-visible:ring-2 has-focus-visible:ring-neutral-950 has-focus-visible:ring-offset-2 max-lg:flex-1',
                            })}
                        >
                            <input
                                type="radio"
                                name="method"
                                value={method.value}
                                checked={data.method === method.value}
                                onChange={() => setData('method', method.value)}
                                className="sr-only"
                            />
                            {data.method === method.value && (
                                <Check
                                    aria-hidden={true}
                                    className="size-4 max-sm:hidden"
                                />
                            )}
                            {method.label}
                        </label>
                    ))}
                </div>
                <FieldError message={errors.method} />
            </fieldset>

            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="amount" label="Amount" error={errors.amount}>
                    <Select
                        id="amount"
                        value={data.amount}
                        onChange={(event) =>
                            setData('amount', event.target.value)
                        }
                    >
                        {request.amounts.map((amount) => (
                            <option key={amount.value} value={amount.value}>
                                {amount.label}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field
                    id="reference_number"
                    label={numbers[data.method] ?? 'Reference number'}
                    error={errors.reference_number}
                >
                    <input
                        id="reference_number"
                        required
                        maxLength={100}
                        value={data.reference_number}
                        onChange={(event) =>
                            setData('reference_number', event.target.value)
                        }
                        aria-invalid={!!errors.reference_number}
                        className={inputClass}
                    />
                </Field>
                <Field
                    id="received_on"
                    label="Date received"
                    error={errors.received_on}
                >
                    <input
                        id="received_on"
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
                {isCheck && (
                    <Field
                        id="cleared_on"
                        label="Date cleared"
                        error={errors.cleared_on}
                        hint="Leave empty until the bank clears it."
                    >
                        <input
                            ref={cleared}
                            id="cleared_on"
                            type="date"
                            min={data.received_on}
                            max={today}
                            value={data.cleared_on}
                            onChange={(event) => {
                                form.clearErrors('cleared_on');
                                setData('cleared_on', event.target.value);
                            }}
                            aria-invalid={!!errors.cleared_on}
                            className={inputClass}
                        />
                    </Field>
                )}
            </div>

            <Attachments
                receipt={data.receipt}
                invoice={data.invoice}
                errors={errors}
                onChange={(kind, file) => {
                    form.clearErrors(kind);
                    setData(kind, file);
                }}
            />

            {isCheck && <CheckNote />}

            <div className="flex flex-col gap-2 lg:flex-row">
                {isCheck ? (
                    <>
                        <StaffButton type="submit" disabled={form.processing}>
                            Save, not cleared yet
                        </StaffButton>
                        <StaffButton
                            type="submit"
                            value="cleared"
                            variant="outline"
                            disabled={form.processing}
                        >
                            Confirm as cleared
                        </StaffButton>
                    </>
                ) : (
                    <StaffButton type="submit" disabled={form.processing}>
                        Confirm payment
                    </StaffButton>
                )}
            </div>
        </form>
    );
}

function ClearCheck({
    check,
    today,
}: {
    check: NonNullable<Due['check']>;
    today: string;
}) {
    const form = useForm<{
        cleared_on: string;
        receipt: File | null;
        invoice: File | null;
    }>({ cleared_on: today, receipt: null, invoice: null });
    const { data, setData, errors } = form;

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(clear(check.id), { preserveScroll: true });
            }}
            className="flex flex-col gap-5"
        >
            <p>
                <strong>Check {check.number}</strong> of {check.amount}
                {check.received && `, received ${check.received}`}.
            </p>
            <Field
                id="cleared_on"
                label="Date cleared"
                error={errors.cleared_on}
                className="sm:max-w-60"
            >
                <input
                    id="cleared_on"
                    type="date"
                    required
                    min={check.received_on}
                    max={today}
                    value={data.cleared_on}
                    onChange={(event) =>
                        setData('cleared_on', event.target.value)
                    }
                    aria-invalid={!!errors.cleared_on}
                    className={inputClass}
                />
            </Field>
            <Attachments
                receipt={data.receipt}
                invoice={data.invoice}
                errors={errors}
                hasReceipt={check.has_receipt}
                onChange={(kind, file) => {
                    form.clearErrors(kind);
                    setData(kind, file);
                }}
            />
            <CheckNote />
            <StaffButton
                type="submit"
                disabled={form.processing}
                className="lg:self-start"
            >
                Confirm as cleared
            </StaffButton>
        </form>
    );
}

function Attachments({
    receipt,
    invoice,
    errors,
    onChange,
    hasReceipt = false,
}: {
    receipt: File | null;
    invoice: File | null;
    errors: { receipt?: string; invoice?: string };
    onChange: (kind: 'receipt' | 'invoice', file: File | null) => void;
    hasReceipt?: boolean;
}) {
    return (
        <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-start">
            {!hasReceipt && (
                <FileField
                    label="Attach receipt"
                    file={receipt}
                    error={errors.receipt}
                    onChange={(file) => onChange('receipt', file)}
                    className="sm:max-w-72"
                />
            )}
            <FileField
                label="Attach BIR invoice"
                file={invoice}
                error={errors.invoice}
                onChange={(file) => onChange('invoice', file)}
                className="sm:max-w-72"
            />
        </div>
    );
}

function CheckNote() {
    return (
        <p className="flex items-start gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-amber-800">
            <Hourglass
                aria-hidden={true}
                className="mt-0.5 size-[18px] shrink-0"
            />
            A check counts as paid only after it clears. The payment status
            stays the same until then.
        </p>
    );
}
