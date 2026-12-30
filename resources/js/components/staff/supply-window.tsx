import { CornerDownRight } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useLeaveCheck } from '@/components/staff/confirm-dialog';
import { Options } from '@/components/staff/inquiry-table';
import { ProjectPhoto } from '@/components/staff/project-photo';
import { Select } from '@/components/staff/select';
import {
    dialogClass,
    dialogTitleClass,
    Field,
    FieldError,
    inputClass,
    labelClass,
    StaffButton,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import type { Option } from '@/types/marketing';
import type { SlabChoices } from '@/types/supply';

/** The frame of a window with a form. On a phone it comes up from the bottom. */
export const windowClass = cn(
    dialogClass,
    'flex flex-col gap-0 overflow-hidden p-0 max-sm:top-auto max-sm:bottom-0 max-sm:max-w-full max-sm:translate-y-0',
);

/**
 * A Supply Operations window. Its title and buttons stay in view while what
 * is between them scrolls. Closing it with something typed asks first.
 */
export function FormDialog({
    onOpenChange,
    title,
    description,
    confirm,
    processing,
    disabled = false,
    danger = false,
    wide = false,
    className,
    summary,
    back = 'Back',
    onBack,
    another,
    onSubmit,
    children,
}: {
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: ReactNode;
    confirm: string;
    processing: boolean;
    /** Nothing is picked or changed yet. */
    disabled?: boolean;
    /** It takes stock out for good. */
    danger?: boolean;
    wide?: boolean;
    /** Another width. */
    className?: string;
    /** Beside the buttons: what is picked so far. */
    summary?: ReactNode;
    /** The name of the first button. */
    back?: string;
    /** Goes to the window before this one. Left out, it closes. */
    onBack?: () => void;
    /** A second way to save, which keeps the window open, or in red one that takes away. */
    another?: {
        label: string;
        danger?: boolean;
        /** Call `saved` once what was typed is kept and the window stays open. */
        onClick: (saved: () => void) => void;
    };
    onSubmit: () => void;
    children: ReactNode;
}) {
    const check = useLeaveCheck(true, () => onOpenChange(false));

    return (
        <Dialog open onOpenChange={(open) => !open && check.leave()}>
            <DialogContent
                className={cn(
                    windowClass,
                    wide ? 'sm:max-w-[680px]' : 'sm:max-w-lg',
                    className,
                )}
                {...(!description && { 'aria-describedby': undefined })}
            >
                <div className="border-b border-neutral-200 px-5 py-4 sm:px-6">
                    <DialogTitle className={dialogTitleClass}>
                        {title}
                    </DialogTitle>
                    {description && (
                        <DialogDescription className="mt-1 pr-6 text-sm text-quiet">
                            {description}
                        </DialogDescription>
                    )}
                </div>
                <form
                    onChange={check.onChange}
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        onSubmit();
                    }}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    <div className="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-5 py-5 sm:px-6 [&>*]:shrink-0">
                        {children}
                    </div>
                    <div className="flex flex-col gap-3 border-t border-neutral-200 bg-neutral-50 px-5 py-4 sm:flex-row sm:items-center sm:justify-end sm:px-6">
                        {summary && (
                            <p
                                aria-live="polite"
                                className="text-sm font-semibold sm:mr-auto"
                            >
                                {summary}
                            </p>
                        )}
                        <div
                            className={cn(
                                'flex gap-2 sm:flex-row',
                                another ? 'flex-col-reverse' : 'justify-end',
                            )}
                        >
                            <StaffButton
                                variant="outline"
                                onClick={onBack ?? check.leave}
                            >
                                {back}
                            </StaffButton>
                            {another && (
                                <StaffButton
                                    variant={
                                        another.danger ? 'danger' : 'outline'
                                    }
                                    disabled={processing || disabled}
                                    onClick={() => another.onClick(check.saved)}
                                >
                                    {another.label}
                                </StaffButton>
                            )}
                            <StaffButton
                                type="submit"
                                variant={danger ? 'danger' : 'solid'}
                                disabled={processing || disabled}
                            >
                                {confirm}
                            </StaffButton>
                        </div>
                    </div>
                </form>
                {check.dialog}
            </DialogContent>
        </Dialog>
    );
}

/** Small labels with their values, side by side. */
export function Facts({ items }: { items: [string, ReactNode][] }) {
    return (
        <dl className="grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-3">
            {items.map(([label, value]) => (
                <div key={label} className="min-w-0">
                    <dt className="text-[13px] text-quiet">{label}</dt>
                    <dd className="text-sm font-semibold break-words">
                        {value}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/** What the window is about, so it is clear before anything changes. */
export function Subject({
    photo,
    name,
    text,
    facts = [],
}: {
    /** Null shows a placeholder. Left out, there is no photo. */
    photo?: string | null;
    name: string;
    text?: string | null;
    facts?: [string, ReactNode][];
}) {
    return (
        <div className="flex flex-col gap-3.5 rounded-md bg-neutral-100 p-4">
            <div className="flex items-center gap-3.5">
                {photo !== undefined && (
                    <ProjectPhoto src={photo} className="size-14 bg-white" />
                )}
                <div className="min-w-0">
                    <p className="font-semibold break-words">{name}</p>
                    {text && (
                        <p className="text-[13px] break-words text-quiet">
                            {text}
                        </p>
                    )}
                </div>
            </div>
            {facts.length > 0 && (
                <div className="border-t border-neutral-200 pt-3.5">
                    <Facts items={facts} />
                </div>
            )}
        </div>
    );
}

/** What a change does, line by line, before it is confirmed. */
export function WhatHappens({ items }: { items: string[] }) {
    return (
        <div className="rounded-md bg-neutral-100 px-3.5 py-3 text-sm">
            <p className="font-semibold">What happens</p>
            <ul className="mt-1.5 flex list-disc flex-col gap-1 pl-[18px]">
                {items.map((item) => (
                    <li key={item}>{item}</li>
                ))}
            </ul>
        </div>
    );
}

/** What happens once it is saved. */
export function Next({ children }: { children: ReactNode }) {
    return (
        <p className="flex gap-2.5 text-[13px] leading-5 text-quiet">
            <CornerDownRight
                aria-hidden={true}
                className="mt-0.5 size-4 shrink-0"
            />
            <span>{children}</span>
        </p>
    );
}

/** A tick box or a radio button in its own frame. */
export function Choice({
    type = 'checkbox',
    name,
    checked,
    disabled = false,
    onChange,
    title,
    note,
    text,
}: {
    type?: 'checkbox' | 'radio';
    name?: string;
    checked: boolean;
    disabled?: boolean;
    onChange: (checked: boolean) => void;
    title: string;
    note?: string | false;
    text?: string;
}) {
    return (
        <label
            className={cn(
                'flex min-h-11 items-start gap-3 rounded-md border px-3.5 py-3 text-sm transition-colors has-focus-visible:ring-2 has-focus-visible:ring-neutral-950 has-focus-visible:ring-offset-2',
                checked
                    ? 'border-neutral-900 bg-neutral-50 ring-1 ring-neutral-900'
                    : 'border-neutral-300 bg-white',
                disabled
                    ? 'bg-neutral-50 text-quiet'
                    : 'cursor-pointer hover:border-neutral-900',
            )}
        >
            <input
                type={type}
                name={name}
                checked={checked}
                disabled={disabled}
                onChange={(event) => onChange(event.target.checked)}
                className="mt-0.5 size-4 shrink-0 accent-neutral-900 outline-none"
            />
            <span className="min-w-0">
                <span className="block font-semibold break-words">{title}</span>
                {text && (
                    <span className="block text-[13px] text-quiet">{text}</span>
                )}
                {note && (
                    <span className="mt-0.5 block text-[13px] font-semibold text-blue-700">
                        {note}
                    </span>
                )}
            </span>
        </label>
    );
}

/** Choices under one question. */
export function Question({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <fieldset className="min-w-0">
            <legend className={cn(labelClass, 'mb-2')}>{label}</legend>
            <div className="grid gap-2 sm:grid-cols-2">{children}</div>
            <FieldError message={error} />
        </fieldset>
    );
}

/** A few short choices in one bar. */
export function Segments<Value extends string>({
    name,
    label,
    value,
    options,
    onChange,
}: {
    name: string;
    label: string;
    value: Value;
    options: [Value, string][];
    onChange: (value: Value) => void;
}) {
    return (
        <fieldset className="min-w-0">
            <legend className={cn(labelClass, 'mb-2')}>{label}</legend>
            <div className="flex divide-x divide-neutral-300 overflow-hidden rounded-md border border-neutral-300">
                {options.map(([option, title]) => (
                    <label key={option} className="flex flex-1 cursor-pointer">
                        <input
                            type="radio"
                            name={name}
                            checked={value === option}
                            onChange={() => onChange(option)}
                            className="peer sr-only"
                        />
                        <span className="flex min-h-11 flex-1 items-center justify-center px-2 text-center text-[13px] leading-4 font-semibold peer-checked:bg-neutral-900 peer-checked:text-neutral-50 peer-focus-visible:ring-2 peer-focus-visible:ring-blue-600 peer-focus-visible:ring-inset hover:bg-neutral-100 peer-checked:hover:bg-neutral-900">
                            {title}
                        </span>
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

/** A number, with what it is counted in at its end. */
export function AmountField({
    id,
    label,
    unit,
    hint,
    value,
    onChange,
    error,
    required = true,
}: {
    id: string;
    label: string;
    unit?: string | null;
    hint?: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    required?: boolean;
}) {
    return (
        <Field id={id} label={label} hint={hint} error={error}>
            <div className="relative">
                <input
                    id={id}
                    inputMode="decimal"
                    autoComplete="off"
                    required={required}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    aria-invalid={!!error}
                    className={cn(
                        inputClass,
                        // Short units leave room for the number on phones.
                        unit && (unit.length > 2 ? 'pr-14' : 'pr-9'),
                    )}
                />
                {unit && (
                    <span
                        aria-hidden={true}
                        className="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-quiet"
                    >
                        {unit}
                    </span>
                )}
            </div>
        </Field>
    );
}

type Slab = { width: string; length: string; thickness: string };

/** The size and thickness of a stone, from the Administrator's lists. */
export function SlabFields({
    data,
    now,
    choices,
    errors,
    onChange,
}: {
    data: Slab;
    /** What it has already, which stays a choice when it is not on the lists. */
    now?: Slab;
    choices: SlabChoices;
    errors: Partial<Record<string, string>>;
    onChange: (changes: Partial<Slab>) => void;
}) {
    const keep = (options: Option[], value: string, label: string) =>
        !value || options.some((option) => option.value === value)
            ? options
            : [{ value, label }, ...options];
    const sizeOf = (slab: Slab) =>
        slab.width && slab.length ? `${slab.width}x${slab.length}` : '';
    const sizeError = errors.width ?? errors.length;

    return (
        <div>
            <div className="grid items-start gap-3 sm:grid-cols-2">
                <Field id="slab-size" label="Size" error={sizeError}>
                    <Select
                        id="slab-size"
                        required
                        value={sizeOf(data)}
                        onChange={(event) => {
                            const [width = '', length = ''] =
                                event.target.value.split('x');
                            onChange({ width, length });
                        }}
                        aria-invalid={!!sizeError}
                    >
                        <option value="">Choose a size</option>
                        <Options
                            options={keep(
                                choices.sizes,
                                now ? sizeOf(now) : '',
                                `${now?.width} x ${now?.length} m`,
                            )}
                        />
                    </Select>
                </Field>
                <Field
                    id="slab-thickness"
                    label="Thickness"
                    error={errors.thickness}
                >
                    <Select
                        id="slab-thickness"
                        required
                        value={data.thickness}
                        onChange={(event) =>
                            onChange({ thickness: event.target.value })
                        }
                        aria-invalid={!!errors.thickness}
                    >
                        <option value="">Choose a thickness</option>
                        <Options
                            options={keep(
                                choices.thicknesses,
                                now?.thickness ?? '',
                                `${now?.thickness} mm`,
                            )}
                        />
                    </Select>
                </Field>
            </div>
            <p className="mt-2 text-[13px] text-quiet">
                Not in the list? The Administrator adds it under Specifications.
            </p>
        </div>
    );
}

export function ReasonField({
    id = 'supply-reason',
    label,
    placeholder,
    value,
    onChange,
    error,
    required = true,
}: {
    id?: string;
    label: string;
    placeholder: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    required?: boolean;
}) {
    return (
        <Field id={id} label={label} error={error}>
            <textarea
                id={id}
                required={required}
                rows={2}
                maxLength={500}
                placeholder={placeholder}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={!!error}
                className={cn(inputClass, 'h-auto py-2.5')}
            />
        </Field>
    );
}

/** An arrival date, today or later. */
export function DateField({
    id,
    label,
    value,
    onChange,
    error,
    required = true,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    required?: boolean;
}) {
    return (
        <Field id={id} label={label} error={error}>
            <input
                id={id}
                type="date"
                required={required}
                // The Swedish format is year-month-day, in the reader's own time zone.
                min={new Date().toLocaleDateString('sv-SE')}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={!!error}
                className={inputClass}
            />
        </Field>
    );
}
