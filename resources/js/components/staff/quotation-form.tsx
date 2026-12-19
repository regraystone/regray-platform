import { useForm } from '@inertiajs/react';
import { ChevronDown, Plus, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import { Details } from '@/components/staff/details';
import { QuotationDrawings } from '@/components/staff/quotation-drawings';
import { QuotationProject } from '@/components/staff/quotation-project';
import {
    ActionBar,
    Field,
    FieldError,
    inputClass,
    Panel,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import { pesos, quotationTotals } from '@/lib/quotation-totals';
import { cn } from '@/lib/utils';
import { update } from '@/routes/sales/quotations';
import type { QuotationDetail, QuotationLine } from '@/types/quotation';

type FormLine = QuotationLine & { key: string };

const newKey = () => Math.random().toString(36).slice(2);

/** Prices a quotation by project, then saves it or sends it to the owner. */
export function QuotationForm({
    quotation,
    onPreview,
}: {
    quotation: QuotationDetail;
    /** Opens the letter, from what is saved. */
    onPreview: (save: (done: () => void) => void) => void;
}) {
    const { reference, revision } = quotation;
    const [isConfirming, setIsConfirming] = useState(false);
    const submitting = useRef(false);
    const [isFull, setIsFull] = useState(
        quotation.initial_payment_type === 'percent' &&
            quotation.initial_payment_value === '100',
    );
    const form = useForm({
        source: (quotation.source === 'upload' ? 'upload' : 'form') as
            | 'form'
            | 'upload',
        letter: null as File | null,
        total: quotation.total_value,
        items: quotation.items.map((item): FormLine => ({
            ...item,
            key: newKey(),
        })),
        discount: quotation.discount,
        delivery: quotation.delivery,
        installation: quotation.installation,
        other_fees: quotation.other_fees,
        initial_payment_type: quotation.initial_payment_type,
        initial_payment_value: quotation.initial_payment_value,
        valid_days: quotation.valid_days,
        letter_subject: quotation.letter_subject,
        opening_message: quotation.opening_message,
        terms: quotation.terms,
        owner_note: quotation.owner_note,
    });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const isUpload = data.source === 'upload';
    const totals = quotationTotals({
        items: data.items,
        discount: data.discount,
        fees: [
            data.delivery,
            data.installation,
            ...data.other_fees.map((fee) => fee.amount),
        ],
        vatRate: quotation.vat_rate,
        uploadedTotal: isUpload ? data.total : null,
        initial: {
            type: data.initial_payment_type,
            value: data.initial_payment_value,
        },
    });

    form.transform((values) => ({
        ...values,
        submit: submitting.current,
        items: values.items.map(
            ({ key: _key, was: _was, project_name: _name, ...item }) => item,
        ),
    }));

    const send = (submit: boolean, done?: () => void) => {
        submitting.current = submit;
        form.submit(update({ inquiry: reference, quotation: revision }), {
            preserveScroll: true,
            preserveState: submit ? 'errors' : true,
            onSuccess: () => {
                form.setDefaults();
                done?.();
            },
        });
    };

    const changeLine = (key: string, changes: Partial<QuotationLine>) => {
        const at = data.items.findIndex((item) => item.key === key);
        const fixed = Object.keys(changes)
            .map((name) => `items.${at}.${name}`)
            .filter((name) => errors[name]);

        if (fixed.length > 0) {
            form.clearErrors(...(fixed as (keyof typeof form.errors)[]));
        }

        setData((current) => ({
            ...current,
            items: current.items.map((item) =>
                item.key === key ? { ...item, ...changes } : item,
            ),
        }));
    };

    const placed = data.items.map((line, at) => ({ line, at }));
    const hasErrors = Object.keys(errors).length > 0;

    const money = (
        name:
            | 'discount'
            | 'delivery'
            | 'installation'
            | 'valid_days'
            | 'initial_payment_value'
            | 'total',
        label: string,
        { step = '0.01', hint }: { step?: string; hint?: string } = {},
    ) => (
        <Field id={name} label={label} error={errors[name]} hint={hint}>
            <input
                id={name}
                type="number"
                inputMode="decimal"
                min="0"
                step={step}
                value={data[name]}
                onChange={(event) => {
                    form.clearErrors(name);
                    setData(name, event.target.value);
                }}
                aria-invalid={!!errors[name]}
                className={inputClass}
            />
        </Field>
    );

    const terms = (
        <Panel
            title="Payment terms"
            bodyClassName="flex flex-col gap-4 p-4 lg:p-5"
        >
            <div
                role="group"
                aria-label="The initial payment is"
                className="flex gap-2"
            >
                {(
                    [
                        ['percent', 'Percent'],
                        ['amount', 'Amount'],
                        ['full', 'Full'],
                    ] as const
                ).map(([type, label]) => {
                    const active =
                        type === 'full'
                            ? isFull
                            : !isFull && data.initial_payment_type === type;

                    return (
                        <button
                            key={type}
                            type="button"
                            aria-pressed={active}
                            onClick={() => {
                                setIsFull(type === 'full');
                                form.clearErrors('initial_payment_value');
                                setData((current) => ({
                                    ...current,
                                    initial_payment_type:
                                        type === 'amount'
                                            ? 'amount'
                                            : 'percent',
                                    initial_payment_value:
                                        type === 'full'
                                            ? '100'
                                            : active
                                              ? current.initial_payment_value
                                              : '',
                                }));
                            }}
                            className={staffButton({
                                variant: active ? 'solid' : 'outline',
                                size: 'small',
                                className: 'max-lg:min-h-11',
                            })}
                        >
                            {label}
                        </button>
                    );
                })}
            </div>
            {!isFull &&
                money(
                    'initial_payment_value',
                    data.initial_payment_type === 'percent'
                        ? 'Initial payment (%)'
                        : 'Initial payment (₱)',
                    {
                        hint: 'Set for this quotation only. The rest is due after completion.',
                    },
                )}
            {isFull && <FieldError message={errors.initial_payment_value} />}
            <Details
                rows={[
                    [
                        isFull ? 'Full payment' : 'Initial payment',
                        pesos(totals.initial),
                    ],
                    ['Balance', pesos(totals.balance)],
                ]}
            />
        </Panel>
    );

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                setIsConfirming(true);
            }}
            className="flex flex-col gap-6"
        >
            {hasErrors && (
                <p
                    role="alert"
                    className="rounded-md border border-rose-200 bg-rose-50 px-4 py-3 font-medium text-rose-700"
                >
                    Some details are missing or not right. They are marked
                    below.
                </p>
            )}

            <div className="flex flex-col gap-6 lg:flex-row lg:items-start">
                <div className="flex min-w-0 flex-col gap-6 lg:flex-1">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-[13px] text-quiet">
                            {isUpload
                                ? 'You are sending a finished file.'
                                : 'Price every project here, or upload a finished file instead.'}
                        </p>
                        <div className="flex gap-2">
                            <StaffButton
                                variant="outline"
                                size="tap"
                                onClick={() => {
                                    form.clearErrors();
                                    setData(
                                        'source',
                                        isUpload ? 'form' : 'upload',
                                    );
                                }}
                            >
                                {isUpload
                                    ? 'Price it here instead'
                                    : 'Upload a finished file'}
                            </StaffButton>
                            {!isUpload && (
                                <StaffButton
                                    variant="outline"
                                    size="tap"
                                    disabled={form.processing}
                                    onClick={() =>
                                        onPreview((done) => send(false, done))
                                    }
                                >
                                    Preview letter
                                </StaffButton>
                            )}
                        </div>
                    </div>

                    {isUpload ? (
                        <UploadPanel
                            letter={data.letter}
                            saved={quotation.letter}
                            error={errors.letter}
                            onPick={(file) => {
                                form.clearErrors('letter');
                                setData('letter', file);
                            }}
                        >
                            {money('total', 'Total (₱)', {
                                hint: 'As written in the file, with VAT.',
                            })}
                            {money('valid_days', 'Valid for (days)', {
                                step: '1',
                            })}
                        </UploadPanel>
                    ) : (
                        <>
                            <FieldError message={errors.items} />
                            {quotation.projects.map((project) => (
                                <QuotationProject
                                    key={project.id}
                                    project={project}
                                    lines={placed.filter(
                                        ({ line }) =>
                                            line.inquiry_project_id ===
                                            project.id,
                                    )}
                                    units={quotation.units}
                                    errors={errors}
                                    onChange={changeLine}
                                    onAdd={() =>
                                        setData('items', [
                                            ...data.items,
                                            {
                                                key: newKey(),
                                                inquiry_project_id: project.id,
                                                inquiry_item_id: null,
                                                project_name: project.name,
                                                name: '',
                                                details: '',
                                                unit: 'pc',
                                                quantity: '1',
                                                unit_price: '',
                                                is_preorder: false,
                                                expected_on: '',
                                                expected: null,
                                                was: null,
                                            },
                                        ])
                                    }
                                    onRemove={(key) => {
                                        form.clearErrors();
                                        setData(
                                            'items',
                                            data.items.filter(
                                                (item) => item.key !== key,
                                            ),
                                        );
                                    }}
                                />
                            ))}
                        </>
                    )}

                    <QuotationDrawings
                        reference={reference}
                        revision={revision}
                        drawings={quotation.drawings}
                        editable
                    />

                    {!isUpload && (
                        <LetterPanel
                            subject={data.letter_subject}
                            opening={data.opening_message}
                            terms={data.terms}
                            errors={errors}
                            onChange={(changes) =>
                                setData((current) => ({
                                    ...current,
                                    ...changes,
                                }))
                            }
                        />
                    )}
                </div>

                <div className="flex flex-col gap-6 lg:w-[350px] lg:shrink-0">
                    {!isUpload && (
                        <Panel
                            title="Cost summary"
                            bodyClassName="flex flex-col gap-4 p-4 lg:p-5"
                        >
                            <div className="grid grid-cols-2 gap-3.5">
                                {money('discount', 'Discount (%)')}
                                {money('delivery', 'Delivery (₱)')}
                                {money('installation', 'Installation (₱)')}
                                {money('valid_days', 'Valid for (days)', {
                                    step: '1',
                                })}
                            </div>
                            <OtherFees
                                fees={data.other_fees}
                                errors={errors}
                                onChange={(fees) => setData('other_fees', fees)}
                            />
                            <Details
                                rows={[
                                    [
                                        quotation.projects.length === 1
                                            ? 'Project'
                                            : `${quotation.projects.length} projects`,
                                        pesos(totals.subtotal),
                                    ],
                                    [
                                        'Discount',
                                        totals.discount > 0
                                            ? pesos(-totals.discount)
                                            : null,
                                    ],
                                    ['Fees', pesos(totals.fees)],
                                    [
                                        `VAT, ${quotation.vat_rate}%`,
                                        pesos(totals.vat),
                                    ],
                                    ['Total', pesos(totals.total)],
                                ]}
                            />
                        </Panel>
                    )}
                    {terms}
                    <section
                        aria-labelledby="send-title"
                        className="flex flex-col gap-3 rounded-md border-2 border-neutral-900 p-4 lg:p-5"
                    >
                        <h2 id="send-title" className="text-base font-semibold">
                            Send to the owner
                        </h2>
                        <p>The client sees it once the owner approves it.</p>
                        <Field
                            id="owner_note"
                            label="Note for the owner"
                            optional
                            error={errors.owner_note}
                        >
                            <textarea
                                id="owner_note"
                                rows={3}
                                maxLength={1000}
                                value={data.owner_note}
                                onChange={(event) =>
                                    setData('owner_note', event.target.value)
                                }
                                className={inputClass}
                            />
                        </Field>
                        <StaffButton
                            type="submit"
                            disabled={form.processing}
                            className="max-lg:hidden"
                        >
                            Submit for approval
                        </StaffButton>
                        <StaffButton
                            variant="outline"
                            disabled={form.processing}
                            onClick={() => send(false)}
                        >
                            {form.processing ? 'Saving…' : 'Save draft'}
                        </StaffButton>
                    </section>
                </div>
            </div>

            <ActionBar>
                <p className="flex items-center justify-between">
                    Total
                    <strong className="text-base">{pesos(totals.total)}</strong>
                </p>
                <StaffButton
                    type="submit"
                    size="bar"
                    disabled={form.processing}
                >
                    Submit for approval
                </StaffButton>
            </ActionBar>

            <ConfirmDialog
                open={isConfirming}
                title={`Submit ${quotation.name} for approval?`}
                description={`Total ${pesos(totals.total)}, valid for ${data.valid_days || '0'} days.${
                    quotation.drawings.length === 0
                        ? ' It has no drawings yet.'
                        : ''
                } You can withdraw it until the owner decides.`}
                confirm="Submit"
                tone="solid"
                onClose={() => setIsConfirming(false)}
                onConfirm={() => {
                    setIsConfirming(false);
                    send(true);
                }}
            />
        </form>
    );
}

function UploadPanel({
    letter,
    saved,
    error,
    onPick,
    children,
}: {
    letter: File | null;
    saved: QuotationDetail['letter'];
    error?: string;
    onPick: (file: File | null) => void;
    children: React.ReactNode;
}) {
    return (
        <Panel
            title="The finished quotation"
            bodyClassName="flex flex-col gap-4 p-4 lg:p-5"
        >
            <div className="flex flex-col gap-2">
                <p>
                    {letter ? (
                        <strong>{letter.name}</strong>
                    ) : saved ? (
                        <a
                            href={saved.url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="font-semibold underline underline-offset-4"
                        >
                            {saved.name}
                        </a>
                    ) : (
                        'One PDF that covers every project, up to 10 MB.'
                    )}
                </p>
                <label
                    className={staffButton({
                        variant: 'outline',
                        size: 'tap',
                        className:
                            'self-start focus-within:ring-2 focus-within:ring-neutral-950 focus-within:ring-offset-2',
                    })}
                >
                    {letter || saved ? 'Pick another file' : 'Pick the file'}
                    <input
                        type="file"
                        accept=".pdf"
                        className="sr-only"
                        onChange={(event) => {
                            onPick(event.target.files?.[0] ?? null);
                            event.target.value = '';
                        }}
                    />
                </label>
                <FieldError message={error} />
            </div>
            <div className="grid gap-4 lg:grid-cols-2">{children}</div>
        </Panel>
    );
}

function OtherFees({
    fees,
    errors,
    onChange,
}: {
    fees: { description: string; amount: string }[];
    errors: Record<string, string | undefined>;
    onChange: (fees: { description: string; amount: string }[]) => void;
}) {
    const change = (
        at: number,
        changes: Partial<{ description: string; amount: string }>,
    ) =>
        onChange(
            fees.map((fee, index) =>
                index === at ? { ...fee, ...changes } : fee,
            ),
        );

    return (
        <div className="flex flex-col gap-2">
            {fees.map((fee, at) => (
                <div key={at} className="flex flex-col gap-1">
                    <div className="grid grid-cols-[1fr_100px_36px] gap-1.5">
                        <input
                            aria-label="Other fee"
                            placeholder="Fee"
                            required
                            maxLength={150}
                            value={fee.description}
                            onChange={(event) =>
                                change(at, { description: event.target.value })
                            }
                            className={inputClass}
                        />
                        <input
                            type="number"
                            min="0.01"
                            step="0.01"
                            required
                            aria-label="Amount of the fee, in pesos"
                            placeholder="₱"
                            value={fee.amount}
                            onChange={(event) =>
                                change(at, { amount: event.target.value })
                            }
                            className={cn(inputClass, 'text-right')}
                        />
                        <button
                            type="button"
                            aria-label={`Remove ${fee.description || 'the fee'}`}
                            onClick={() =>
                                onChange(
                                    fees.filter((_, index) => index !== at),
                                )
                            }
                            className="grid min-h-11 cursor-pointer place-items-center rounded-md hover:bg-neutral-100"
                        >
                            <X aria-hidden={true} className="size-4" />
                        </button>
                    </div>
                    <FieldError
                        message={
                            errors[`other_fees.${at}.description`] ??
                            errors[`other_fees.${at}.amount`]
                        }
                    />
                </div>
            ))}
            {fees.length < 10 && (
                <button
                    type="button"
                    onClick={() =>
                        onChange([...fees, { description: '', amount: '' }])
                    }
                    className="flex min-h-9 cursor-pointer items-center gap-1.5 self-start text-[13px] font-semibold underline underline-offset-4 max-lg:min-h-11"
                >
                    <Plus aria-hidden={true} className="size-4" />
                    Add another fee
                </button>
            )}
        </div>
    );
}

/** The wording of the letter, besides what the system fills in. */
function LetterPanel({
    subject,
    opening,
    terms,
    errors,
    onChange,
}: {
    subject: string;
    opening: string;
    terms: string[];
    errors: Record<string, string | undefined>;
    onChange: (
        changes: Partial<{
            letter_subject: string;
            opening_message: string;
            terms: string[];
        }>,
    ) => void;
}) {
    return (
        <Panel
            title="The letter"
            bodyClassName="flex flex-col gap-4 p-4 lg:p-5"
        >
            <Field
                id="letter_subject"
                label="Subject"
                error={errors.letter_subject}
            >
                <input
                    id="letter_subject"
                    maxLength={255}
                    value={subject}
                    onChange={(event) =>
                        onChange({ letter_subject: event.target.value })
                    }
                    className={inputClass}
                />
            </Field>
            <Field
                id="opening_message"
                label="Opening message"
                error={errors.opening_message}
            >
                <textarea
                    id="opening_message"
                    rows={3}
                    maxLength={2000}
                    value={opening}
                    onChange={(event) =>
                        onChange({ opening_message: event.target.value })
                    }
                    className={inputClass}
                />
            </Field>
            <details className="group">
                <summary className="flex min-h-11 cursor-pointer items-center justify-between font-semibold">
                    Other terms ({terms.length})
                    <ChevronDown
                        aria-hidden
                        className="size-5 group-open:rotate-180"
                    />
                </summary>
                <div className="mt-2 flex flex-col gap-2">
                    <p className="text-[13px] text-quiet">
                        The payment terms and the days it is valid are added by
                        themselves. A line that starts with a dash goes under
                        the one above it.
                    </p>
                    {terms.map((term, at) => (
                        <div key={at} className="flex items-start gap-1.5">
                            <div className="min-w-0 flex-1">
                                <textarea
                                    aria-label={`Term ${at + 1}`}
                                    required
                                    rows={2}
                                    maxLength={2000}
                                    value={term}
                                    onChange={(event) =>
                                        onChange({
                                            terms: terms.map((other, index) =>
                                                index === at
                                                    ? event.target.value
                                                    : other,
                                            ),
                                        })
                                    }
                                    className={cn(
                                        inputClass,
                                        'field-sizing-content',
                                    )}
                                />
                                <FieldError message={errors[`terms.${at}`]} />
                            </div>
                            <button
                                type="button"
                                aria-label={`Remove term ${at + 1}`}
                                onClick={() =>
                                    onChange({
                                        terms: terms.filter(
                                            (_, index) => index !== at,
                                        ),
                                    })
                                }
                                className="grid size-11 shrink-0 cursor-pointer place-items-center rounded-md hover:bg-neutral-100"
                            >
                                <X aria-hidden={true} className="size-4" />
                            </button>
                        </div>
                    ))}
                    <StaffButton
                        variant="outline"
                        size="tap"
                        className="self-start"
                        onClick={() => onChange({ terms: [...terms, ''] })}
                    >
                        <Plus aria-hidden={true} className="size-4" />
                        Add a term
                    </StaffButton>
                </div>
            </details>
        </Panel>
    );
}
