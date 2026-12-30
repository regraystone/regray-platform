import { ImageIcon, Plus, X } from 'lucide-react';
import { useEffect, useId, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { Select } from '@/components/staff/select';
import {
    Field,
    FieldError,
    inputClass,
    labelClass,
    staffButton,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import type { Option } from '@/types/catalog';

/** A text box with its label. */
export function TextField({
    id,
    label,
    value,
    onChange,
    error,
    hint,
    required = false,
    max,
    type = 'text',
    step,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    hint?: string;
    required?: boolean;
    max?: number;
    type?: 'text' | 'number' | 'url';
    step?: string;
}) {
    return (
        <Field id={id} label={label} error={error} hint={hint}>
            <input
                id={id}
                type={type}
                step={step}
                min={type === 'number' ? 0 : undefined}
                required={required}
                maxLength={type === 'number' ? undefined : max}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={!!error}
                className={inputClass}
            />
        </Field>
    );
}

/** A longer text, such as a description. */
export function TextAreaField({
    id,
    label,
    value,
    onChange,
    error,
    hint,
    required = false,
    max,
    tall = false,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    hint?: string;
    required?: boolean;
    max?: number;
    /** Starts with a third line. */
    tall?: boolean;
}) {
    return (
        <Field id={id} label={label} error={error} hint={hint}>
            <textarea
                id={id}
                rows={2}
                required={required}
                maxLength={max}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={!!error}
                className={cn(
                    inputClass,
                    'field-sizing-content max-h-52 min-h-[60px] resize-y',
                    tall && 'min-h-[82px]',
                )}
            />
        </Field>
    );
}

/** Short lines typed in one box, one on each line. */
export function LinesField({
    id,
    label,
    lines = [],
    onChange,
    error,
    hint,
}: {
    id: string;
    label: string;
    /** What it starts with. */
    lines?: string[];
    onChange: (lines: string[]) => void;
    error?: string;
    hint?: string;
}) {
    // Kept as typed, so a new line does not vanish while it is still empty.
    const [text, setText] = useState(lines.join('\n'));

    return (
        <TextAreaField
            id={id}
            label={label}
            value={text}
            onChange={(next) => {
                setText(next);
                onChange(
                    next
                        .split('\n')
                        .map((line) => line.trim())
                        .filter(Boolean),
                );
            }}
            error={error}
            hint={hint}
        />
    );
}

/** Items found by typing their name, such as the stones a project used. */
export function NamesField({
    id,
    label,
    options,
    value,
    onChange,
    error,
    hint,
}: {
    id: string;
    label: string;
    options: Option[];
    value: string[];
    onChange: (value: string[]) => void;
    error?: string;
    hint?: string;
}) {
    const [text, setText] = useState('');
    const add = (typed: string) => {
        const name = typed.trim().toLowerCase();
        const found = options.find(
            (option) =>
                option.label.toLowerCase() === name &&
                !value.includes(option.value),
        );

        if (found) {
            onChange([...value, found.value]);
        }

        setText(found ? '' : typed);
    };

    return (
        <Field id={id} label={label} error={error} hint={hint}>
            <div className="flex min-h-11 flex-wrap items-center gap-1.5 border border-neutral-300 px-2 py-1.5 focus-within:border-neutral-950 focus-within:ring-1 focus-within:ring-neutral-950">
                {value.map((one) => {
                    const name =
                        options.find((option) => option.value === one)?.label ??
                        'No longer listed';

                    return (
                        <span
                            key={one}
                            className="inline-flex items-center rounded-md bg-neutral-100 pl-2.5 text-sm"
                        >
                            {name}
                            <button
                                type="button"
                                aria-label={`Remove ${name}`}
                                onClick={() =>
                                    onChange(
                                        value.filter((other) => other !== one),
                                    )
                                }
                                className="grid size-11 cursor-pointer place-items-center rounded-md outline-none hover:bg-neutral-200 focus-visible:ring-2 focus-visible:ring-neutral-950"
                            >
                                <X aria-hidden={true} className="size-3.5" />
                            </button>
                        </span>
                    );
                })}
                <input
                    id={id}
                    list={`${id}-names`}
                    autoComplete="off"
                    value={text}
                    onChange={(event) => add(event.target.value)}
                    onKeyDown={(event) => {
                        // Enter would save the whole form.
                        if (event.key === 'Enter') {
                            event.preventDefault();
                        }
                    }}
                    aria-invalid={!!error}
                    className="min-h-8 min-w-40 flex-1 bg-transparent px-1 text-base outline-none lg:text-sm"
                />
                <datalist id={`${id}-names`}>
                    {options
                        .filter((option) => !value.includes(option.value))
                        .map((option) => (
                            <option key={option.value} value={option.label} />
                        ))}
                </datalist>
            </div>
        </Field>
    );
}

/** A button of an edit window that shows or hides the item, and what it does. */
export function WebsiteButton({
    label,
    text,
    onClick,
}: {
    label: string;
    text: string;
    onClick: () => void;
}) {
    return (
        <div className="flex flex-wrap items-center gap-3 border-t border-neutral-200 pt-5">
            <button
                type="button"
                onClick={onClick}
                className={staffButton({
                    variant: 'outline',
                    size: 'tap',
                    className: 'min-h-11',
                })}
            >
                {label}
            </button>
            <p className="min-w-0 flex-1 text-[13px] text-quiet max-sm:basis-full">
                {text}
            </p>
        </div>
    );
}

/** The first error of a field or of one of its rows. */
export const firstError = (errors: Errors, field: string) =>
    errors[field] ??
    Object.entries(errors).find(([key]) => key.startsWith(`${field}.`))?.[1];

/** One choice from a list. */
export function SelectField({
    id,
    label,
    value,
    options,
    onChange,
    error,
    hint,
    placeholder,
    required = false,
    disabled = false,
}: {
    id: string;
    label: string;
    value: string;
    options: Option[];
    onChange: (value: string) => void;
    error?: string;
    hint?: string;
    /** The empty choice, such as "Choose a brand". */
    placeholder?: string;
    required?: boolean;
    disabled?: boolean;
}) {
    return (
        <Field id={id} label={label} error={error} hint={hint}>
            <Select
                id={id}
                required={required}
                disabled={disabled}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={!!error}
            >
                {placeholder !== undefined && (
                    <option value="" disabled={required}>
                        {placeholder}
                    </option>
                )}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </Select>
        </Field>
    );
}

/** A price in pesos and what it is for, such as one square metre. */
export function PriceFields({
    id,
    price,
    unit,
    units,
    onChange,
    errors,
    hint,
}: {
    id: string;
    price: string;
    unit: string;
    units: Option[];
    onChange: (value: { price: string; unit: string }) => void;
    errors: { price?: string; unit?: string };
    hint?: string;
}) {
    return (
        <div className="flex flex-col gap-1.5">
            <div className="grid grid-cols-2 items-end gap-3">
                <Field
                    id={`${id}-price`}
                    label="Price (₱)"
                    error={errors.price}
                >
                    <input
                        id={`${id}-price`}
                        type="number"
                        min="0.01"
                        step="0.01"
                        inputMode="decimal"
                        value={price}
                        onChange={(event) =>
                            onChange({ price: event.target.value, unit })
                        }
                        aria-invalid={!!errors.price}
                        className={inputClass}
                    />
                </Field>
                <SelectField
                    id={`${id}-unit`}
                    label="Per"
                    value={unit}
                    options={units}
                    onChange={(next) => onChange({ price, unit: next })}
                    error={errors.unit}
                />
            </div>
            {hint && <p className="text-[13px] text-quiet">{hint}</p>}
        </div>
    );
}

/** One thing that is so or not, such as "Can be backlit". */
export function CheckField({
    label,
    checked,
    onChange,
    error,
    disabled = false,
}: {
    label: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
    error?: string;
    disabled?: boolean;
}) {
    return (
        <div className="min-w-0">
            <label className="flex min-h-8 cursor-pointer items-center gap-2.5 text-sm max-lg:min-h-11">
                <input
                    type="checkbox"
                    checked={checked}
                    disabled={disabled}
                    onChange={(event) => onChange(event.target.checked)}
                    className="size-[18px] shrink-0 cursor-pointer accent-neutral-900 outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2"
                />
                <span className="min-w-0 break-words">{label}</span>
            </label>
            <FieldError message={error} />
        </div>
    );
}

/** Several items ticked from a list. The ticked ones keep their order, and a new one goes last. */
export function ChecksField({
    label,
    options,
    value,
    onChange,
    error,
    hint,
    split = false,
}: {
    label: string;
    options: Option[];
    value: string[];
    onChange: (value: string[]) => void;
    error?: string;
    hint?: string;
    /** In two columns. */
    split?: boolean;
}) {
    return (
        <fieldset className="min-w-0">
            <legend className="mb-1 text-sm font-semibold">{label}</legend>
            <div className={cn(split && 'grid gap-x-4 sm:grid-cols-2')}>
                {options.map((option) => (
                    <CheckField
                        key={option.value}
                        label={option.label}
                        checked={value.includes(option.value)}
                        onChange={(checked) =>
                            onChange(
                                checked
                                    ? [...value, option.value]
                                    : value.filter(
                                          (one) => one !== option.value,
                                      ),
                            )
                        }
                    />
                ))}
            </div>
            {options.length === 0 && (
                <p className="text-sm text-quiet">Nothing to pick yet.</p>
            )}
            {hint && !error && (
                <p className="mt-1 text-[13px] text-quiet">{hint}</p>
            )}
            <FieldError message={error} />
        </fieldset>
    );
}

/** The address to show a picked file at, until the drawer closes. */
function usePreview(file: File | null): string | null {
    const url = useMemo(
        () => (file ? URL.createObjectURL(file) : null),
        [file],
    );

    useEffect(
        () => () => {
            if (url) {
                URL.revokeObjectURL(url);
            }
        },
        [url],
    );

    return url;
}

/** The plain buttons beside a picture. */
const pictureButton =
    'inline-flex min-h-11 cursor-pointer items-center rounded-md border border-neutral-300 bg-white px-3.5 text-[13px] font-semibold outline-none hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-950';

const PICTURE_TYPES = '.jpg,.jpeg,.png,.webp';

/** One picture, such as a logo or a thumbnail: the saved one, or a new one picked. */
export function ImageField({
    label,
    current,
    file,
    onChange,
    removed = false,
    onRemove,
    error,
    hint,
    dark = false,
}: {
    label: string;
    current: string | null;
    file: File | null;
    onChange: (file: File | null) => void;
    /** Whether the saved picture is taken off. */
    removed?: boolean;
    /** Given when the picture can be left empty. */
    onRemove?: (removed: boolean) => void;
    error?: string;
    hint?: string;
    /** On a dark ground, for a white logo. */
    dark?: boolean;
}) {
    const id = useId();
    const preview = usePreview(file);
    const shown = preview ?? (removed ? null : current);

    return (
        <div className="flex flex-col gap-1.5">
            <p className={labelClass}>{label}</p>
            <div className="flex items-start gap-3">
                <div
                    className={cn(
                        'grid h-11 w-16 shrink-0 place-items-center overflow-hidden rounded-md border border-neutral-200 bg-neutral-50',
                        dark && shown && 'bg-neutral-900 p-1',
                    )}
                >
                    {shown ? (
                        <img
                            src={shown}
                            alt=""
                            className={cn(
                                'size-full',
                                dark ? 'object-contain' : 'object-cover',
                            )}
                        />
                    ) : (
                        <ImageIcon
                            aria-hidden={true}
                            className="size-4 text-quiet"
                        />
                    )}
                </div>
                <div className="flex flex-wrap gap-2">
                    <label
                        htmlFor={id}
                        className={cn(
                            pictureButton,
                            'focus-within:ring-2 focus-within:ring-neutral-950 focus-within:ring-offset-2',
                        )}
                    >
                        {shown ? 'Change picture' : 'Choose picture'}
                        <input
                            id={id}
                            type="file"
                            accept={PICTURE_TYPES}
                            className="sr-only"
                            onChange={(event) => {
                                const picked = event.target.files?.[0] ?? null;
                                event.target.value = '';

                                if (picked) {
                                    onChange(picked);
                                    onRemove?.(false);
                                }
                            }}
                        />
                    </label>
                    {shown && (file || onRemove) && (
                        <button
                            type="button"
                            onClick={() => {
                                if (file) {
                                    onChange(null);
                                } else {
                                    onRemove?.(true);
                                }
                            }}
                            className={pictureButton}
                        >
                            Remove
                        </button>
                    )}
                </div>
            </div>
            {hint && !error && <p className="text-[13px] text-quiet">{hint}</p>}
            <FieldError message={error} />
        </div>
    );
}

/** A small square button inside a field, such as Remove. */
export function SmallButton({
    label,
    disabled = false,
    onClick,
    children,
}: {
    label: string;
    disabled?: boolean;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            aria-label={label}
            disabled={disabled}
            onClick={onClick}
            className="grid size-11 shrink-0 cursor-pointer place-items-center rounded-md outline-none hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-950 disabled:cursor-default disabled:opacity-30 [fieldset:disabled_&]:hidden"
        >
            {children}
        </button>
    );
}

/**
 * Rows the user adds and removes, such as a brand's facts. `render` draws
 * one row's own inputs.
 */
export function RowsField<T>({
    label,
    rows,
    onChange,
    blank,
    render,
    addLabel,
    max,
    error,
    hint,
}: {
    label?: string;
    rows: T[];
    onChange: (rows: T[]) => void;
    blank: () => T;
    render: (row: T, change: (row: T) => void, index: number) => ReactNode;
    addLabel: string;
    max: number;
    error?: string;
    hint?: string;
}) {
    return (
        <div className="flex flex-col gap-1.5">
            {label && <p className={labelClass}>{label}</p>}
            {rows.length > 0 && (
                <ul className="flex flex-col gap-2">
                    {rows.map((row, index) => (
                        <li key={index} className="flex items-start gap-2">
                            <div className="flex min-w-0 flex-1 flex-col gap-2 sm:flex-row">
                                {render(
                                    row,
                                    (next) =>
                                        onChange(
                                            rows.map((one, at) =>
                                                at === index ? next : one,
                                            ),
                                        ),
                                    index,
                                )}
                            </div>
                            <SmallButton
                                label={`Remove row ${index + 1}`}
                                onClick={() =>
                                    onChange(
                                        rows.filter((_, at) => at !== index),
                                    )
                                }
                            >
                                <X aria-hidden={true} className="size-4" />
                            </SmallButton>
                        </li>
                    ))}
                </ul>
            )}
            {rows.length < max && (
                <div>
                    <button
                        type="button"
                        onClick={() => onChange([...rows, blank()])}
                        className={staffButton({
                            variant: 'outline',
                            size: 'tap',
                            className: '[fieldset:disabled_&]:hidden',
                        })}
                    >
                        <Plus aria-hidden={true} className="size-4" />
                        {addLabel}
                    </button>
                </div>
            )}
            {hint && !error && <p className="text-[13px] text-quiet">{hint}</p>}
            <FieldError message={error} />
        </div>
    );
}

/** An input inside a row of RowsField, labelled for screen readers only. */
export function RowInput({
    label,
    value,
    onChange,
    max,
    error,
    type = 'text',
    className,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    max?: number;
    error?: string;
    type?: 'text' | 'url';
    className?: string;
}) {
    return (
        <span className={cn('flex min-w-0 flex-1 flex-col gap-1', className)}>
            <input
                type={type}
                aria-label={label}
                placeholder={label}
                maxLength={max}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={!!error}
                className={inputClass}
            />
            <FieldError message={error} />
        </span>
    );
}

/** The errors of a form, read by a field's key such as "facts.0.label". */
export type Errors = Partial<Record<string, string>>;

/** Keeps a drawer's form while it is open, and starts it again for another item. */
export function useDrawer<T>() {
    const [state, setState] = useState<{
        mode: 'add' | 'view' | 'edit';
        item: T | null;
    } | null>(null);

    return {
        state,
        add: () => setState({ mode: 'add', item: null }),
        view: (item: T) => setState({ mode: 'view', item }),
        edit: (item: T) => setState({ mode: 'edit', item }),
        close: () => setState(null),
        toEdit: () => setState((now) => (now ? { ...now, mode: 'edit' } : now)),
    };
}
