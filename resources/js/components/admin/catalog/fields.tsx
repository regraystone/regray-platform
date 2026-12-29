import { ArrowDown, ArrowUp, ImagePlus, Plus, X } from 'lucide-react';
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
import type { Option, SavedImage } from '@/types/catalog';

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
        <Field
            id={id}
            label={label}
            error={error}
            hint={hint}
            optional={!required}
        >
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
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    hint?: string;
    required?: boolean;
    max?: number;
}) {
    return (
        <Field
            id={id}
            label={label}
            error={error}
            hint={hint}
            optional={!required}
        >
            <textarea
                id={id}
                rows={4}
                required={required}
                maxLength={max}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={!!error}
                className={cn(inputClass, 'min-h-24 resize-y')}
            />
        </Field>
    );
}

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

/** An on or off setting, such as "Can be backlit". */
export function SwitchField({
    id,
    label,
    hint,
    checked,
    onChange,
    error,
    disabled = false,
}: {
    id: string;
    label: string;
    hint?: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
    error?: string;
    disabled?: boolean;
}) {
    return (
        <div className="flex flex-col gap-1">
            <div className="flex items-center justify-between gap-4">
                <div className="min-w-0">
                    <p id={`${id}-label`} className="text-sm font-semibold">
                        {label}
                    </p>
                    {hint && (
                        <p className="mt-0.5 text-[13px] text-quiet">{hint}</p>
                    )}
                </div>
                <SwitchButton
                    id={id}
                    labelledBy={`${id}-label`}
                    on={checked}
                    disabled={disabled}
                    onClick={() => onChange(!checked)}
                />
            </div>
            <FieldError message={error} />
        </div>
    );
}

/** The switch itself. A row of a table uses it to turn its item on or off. */
export function SwitchButton({
    id,
    on,
    label,
    labelledBy,
    disabled = false,
    onClick,
}: {
    id?: string;
    on: boolean;
    label?: string;
    labelledBy?: string;
    disabled?: boolean;
    onClick: () => void;
}) {
    return (
        <button
            id={id}
            type="button"
            role="switch"
            aria-checked={on}
            aria-label={label}
            aria-labelledby={labelledBy}
            disabled={disabled}
            onClick={onClick}
            className="grid min-h-11 shrink-0 cursor-pointer place-items-center rounded-full outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2 disabled:cursor-default disabled:opacity-50"
        >
            <span
                className={cn(
                    'block h-6 w-11 rounded-full p-0.5 transition-colors',
                    on ? 'bg-neutral-900' : 'bg-neutral-400',
                )}
            >
                <span
                    className={cn(
                        'block size-5 rounded-full bg-white transition-transform',
                        on && 'translate-x-5',
                    )}
                />
            </span>
        </button>
    );
}

/** The slug, made from the name when the item is added and never changed. */
export function SlugField({ slug }: { slug: string | null }) {
    return (
        <div className="flex flex-col gap-1.5">
            <p className={labelClass}>Slug</p>
            <p className="min-h-11 border border-dashed border-neutral-300 bg-neutral-50 px-3 py-2.5 text-sm break-all text-quiet">
                {slug ?? 'Made from the name when it is added'}
            </p>
            <p className="text-[13px] text-quiet">
                Links use it, so it does not change.
            </p>
        </div>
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
}) {
    const id = useId();
    const preview = usePreview(file);
    const shown = preview ?? (removed ? null : current);

    return (
        <div className="flex flex-col gap-1.5">
            <p className={labelClass}>{label}</p>
            <div className="flex items-center gap-4">
                <div className="grid size-24 shrink-0 place-items-center overflow-hidden rounded-md border border-neutral-200 bg-neutral-50">
                    {shown ? (
                        <img
                            src={shown}
                            alt=""
                            className="size-full object-cover"
                        />
                    ) : (
                        <ImagePlus
                            aria-hidden={true}
                            className="size-6 text-quiet"
                        />
                    )}
                </div>
                <div className="flex flex-wrap gap-2">
                    <label
                        htmlFor={id}
                        className={staffButton({
                            variant: 'outline',
                            size: 'small',
                            className:
                                'focus-within:ring-2 focus-within:ring-neutral-950 focus-within:ring-offset-2 [fieldset:disabled_&]:pointer-events-none [fieldset:disabled_&]:opacity-50',
                        })}
                    >
                        {shown ? 'Replace' : 'Choose picture'}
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
                            className={staffButton({
                                variant: 'outline',
                                size: 'small',
                            })}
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

/** More pictures: the saved ones kept, in order, and new ones added. */
export function GalleryField({
    label,
    saved,
    keep,
    onKeep,
    files,
    onFiles,
    error,
    max = 12,
}: {
    label: string;
    saved: SavedImage[];
    keep: number[];
    onKeep: (keep: number[]) => void;
    files: File[];
    onFiles: (files: File[]) => void;
    error?: string;
    max?: number;
}) {
    const id = useId();
    const kept = keep
        .map((imageId) => saved.find((image) => image.id === imageId))
        .filter((image): image is SavedImage => image !== undefined);
    const isFull = kept.length + files.length >= max;

    return (
        <div className="flex flex-col gap-1.5">
            <p className={labelClass}>{label}</p>
            <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                {kept.map((image) => (
                    <Thumb
                        key={image.id}
                        url={image.url}
                        label="Remove this picture"
                        onRemove={() =>
                            onKeep(keep.filter((one) => one !== image.id))
                        }
                    />
                ))}
                {files.map((file, index) => (
                    <NewThumb
                        key={`${file.name}-${index}`}
                        file={file}
                        onRemove={() =>
                            onFiles(files.filter((_, at) => at !== index))
                        }
                    />
                ))}
                {!isFull && (
                    <li>
                        <label
                            htmlFor={id}
                            className="grid aspect-square cursor-pointer place-items-center rounded-md border border-dashed border-neutral-300 text-quiet focus-within:ring-2 focus-within:ring-neutral-950 hover:bg-neutral-50 [fieldset:disabled_&]:pointer-events-none [fieldset:disabled_&]:opacity-50"
                        >
                            <span className="flex flex-col items-center gap-1 text-xs font-semibold">
                                <Plus aria-hidden={true} className="size-5" />
                                Add
                            </span>
                            <input
                                id={id}
                                type="file"
                                multiple
                                accept={PICTURE_TYPES}
                                className="sr-only"
                                onChange={(event) => {
                                    const picked = Array.from(
                                        event.target.files ?? [],
                                    );
                                    event.target.value = '';
                                    onFiles(
                                        [...files, ...picked].slice(
                                            0,
                                            max - kept.length,
                                        ),
                                    );
                                }}
                            />
                        </label>
                    </li>
                )}
            </ul>
            <p className="text-[13px] text-quiet">
                JPG, PNG or WebP, up to 10 MB each, {max} at most.
            </p>
            <FieldError message={error} />
        </div>
    );
}

function NewThumb({ file, onRemove }: { file: File; onRemove: () => void }) {
    const url = usePreview(file);

    return url ? (
        <Thumb url={url} label={`Remove ${file.name}`} onRemove={onRemove} />
    ) : null;
}

function Thumb({
    url,
    label,
    onRemove,
}: {
    url: string;
    label: string;
    onRemove: () => void;
}) {
    return (
        <li className="relative aspect-square overflow-hidden rounded-md border border-neutral-200">
            <img src={url} alt="" className="size-full object-cover" />
            <button
                type="button"
                aria-label={label}
                onClick={onRemove}
                className="absolute top-1 right-1 grid size-8 cursor-pointer place-items-center rounded-md bg-white/90 hover:bg-white [fieldset:disabled_&]:hidden"
            >
                <X aria-hidden={true} className="size-4" />
            </button>
        </li>
    );
}

/**
 * Several items picked from a list, such as a stone type's finishes. With
 * `ordered`, they keep the order they are listed in and can be moved.
 */
export function PickField({
    id,
    label,
    options,
    value,
    onChange,
    error,
    hint,
    ordered = false,
    addLabel = 'Add',
}: {
    id: string;
    label: string;
    options: Option[];
    value: string[];
    onChange: (value: string[]) => void;
    error?: string;
    hint?: string;
    ordered?: boolean;
    addLabel?: string;
}) {
    const picked = value.map(
        (one) =>
            options.find((option) => option.value === one) ?? {
                value: one,
                label: 'No longer listed',
            },
    );
    const left = options.filter((option) => !value.includes(option.value));
    const move = (from: number, to: number) => {
        const next = [...value];
        [next[from], next[to]] = [next[to], next[from]];
        onChange(next);
    };

    return (
        <Field id={id} label={label} error={error} hint={hint}>
            {picked.length > 0 && (
                <ul className="flex flex-col divide-y divide-neutral-200 border border-neutral-200">
                    {picked.map((option, index) => (
                        <li
                            key={option.value}
                            className="flex min-h-11 items-center gap-1 py-1 pr-1 pl-3 text-sm"
                        >
                            <span className="min-w-0 flex-1 truncate">
                                {option.label}
                            </span>
                            {ordered && (
                                <>
                                    <SmallButton
                                        label={`Move ${option.label} up`}
                                        disabled={index === 0}
                                        onClick={() => move(index, index - 1)}
                                    >
                                        <ArrowUp
                                            aria-hidden={true}
                                            className="size-4"
                                        />
                                    </SmallButton>
                                    <SmallButton
                                        label={`Move ${option.label} down`}
                                        disabled={index === picked.length - 1}
                                        onClick={() => move(index, index + 1)}
                                    >
                                        <ArrowDown
                                            aria-hidden={true}
                                            className="size-4"
                                        />
                                    </SmallButton>
                                </>
                            )}
                            <SmallButton
                                label={`Remove ${option.label}`}
                                onClick={() =>
                                    onChange(
                                        value.filter(
                                            (one) => one !== option.value,
                                        ),
                                    )
                                }
                            >
                                <X aria-hidden={true} className="size-4" />
                            </SmallButton>
                        </li>
                    ))}
                </ul>
            )}
            {left.length > 0 && (
                <Select
                    id={id}
                    value=""
                    onChange={(event) =>
                        event.target.value &&
                        onChange([...value, event.target.value])
                    }
                >
                    <option value="">{addLabel}</option>
                    {left.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </Select>
            )}
            {picked.length === 0 && left.length === 0 && (
                <p className="text-sm text-quiet">Nothing to pick yet.</p>
            )}
        </Field>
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
            className="grid size-9 shrink-0 cursor-pointer place-items-center rounded-md outline-none hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-950 disabled:cursor-default disabled:opacity-30 [fieldset:disabled_&]:hidden"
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
    label: string;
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
            <p className={labelClass}>{label}</p>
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
                            size: 'small',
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
