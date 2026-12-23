import { useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import {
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
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { arrived, date } from '@/routes/supply/preorders';
import type { PreorderBrief } from '@/types/supply';

/** A Supply Operations window: a title, what it does, its fields and the button. */
export function FormDialog({
    open,
    onOpenChange,
    title,
    description,
    confirm,
    processing,
    onSubmit,
    children,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: ReactNode;
    confirm: string;
    processing: boolean;
    onSubmit: () => void;
    children?: ReactNode;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className={dialogClass}>
                <DialogTitle className={dialogTitleClass}>{title}</DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    {description}
                </DialogDescription>
                <form
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        onSubmit();
                    }}
                    className="flex flex-col gap-4"
                >
                    {children}
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <StaffButton
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Back
                        </StaffButton>
                        <StaffButton
                            type="submit"
                            disabled={processing}
                            className={cn(processing && 'pointer-events-none')}
                        >
                            {confirm}
                        </StaffButton>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Where stock is kept, picked from the places used before or typed in. */
export function LocationField({
    id,
    value,
    onChange,
    locations,
    error,
    label = 'Location',
}: {
    id: string;
    value: string;
    onChange: (value: string) => void;
    locations: string[];
    error?: string;
    label?: string;
}) {
    return (
        <Field id={id} label={label} error={error}>
            <input
                id={id}
                list={`${id}-list`}
                maxLength={60}
                autoComplete="off"
                placeholder="Rack A-04"
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={!!error}
                className={inputClass}
            />
            <datalist id={`${id}-list`}>
                {locations.map((name) => (
                    <option key={name} value={name} />
                ))}
            </datalist>
        </Field>
    );
}

type Arriving = PreorderBrief & {
    name: string;
    kind: 'slab' | 'quantity' | 'furniture';
    width?: string;
    length?: string;
    thickness?: string;
};

/**
 * A preorder that arrived. A stone goes into the inventory, held for its
 * order. Finished furniture is checked, then goes straight to its project.
 */
export function ArrivalDialog({
    preorder,
    locations,
    onOpenChange,
}: {
    preorder: Arriving;
    locations: string[];
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        width: preorder.width ?? '',
        length: preorder.length ?? '',
        thickness: preorder.thickness ?? '',
        location: '',
        checked: false,
    });
    const furniture = preorder.kind === 'furniture';

    return (
        <FormDialog
            open
            onOpenChange={onOpenChange}
            title={`${preorder.name} arrived`}
            description={
                furniture
                    ? 'Check the piece first. It goes straight to its project and never enters the inventory.'
                    : 'It goes into the inventory, held for its order. Then you can release it.'
            }
            confirm="Mark as arrived"
            processing={form.processing}
            onSubmit={() =>
                form.submit(arrived(preorder.id), {
                    preserveScroll: true,
                    onSuccess: () => onOpenChange(false),
                })
            }
        >
            {preorder.kind === 'slab' && (
                <div className="grid grid-cols-3 gap-3">
                    <Field
                        id="arrived-width"
                        label="Width (m)"
                        error={form.errors.width}
                    >
                        <input
                            id="arrived-width"
                            inputMode="decimal"
                            required
                            value={form.data.width}
                            onChange={(event) =>
                                form.setData('width', event.target.value)
                            }
                            aria-invalid={!!form.errors.width}
                            className={inputClass}
                        />
                    </Field>
                    <Field
                        id="arrived-length"
                        label="Length (m)"
                        error={form.errors.length}
                    >
                        <input
                            id="arrived-length"
                            inputMode="decimal"
                            required
                            value={form.data.length}
                            onChange={(event) =>
                                form.setData('length', event.target.value)
                            }
                            aria-invalid={!!form.errors.length}
                            className={inputClass}
                        />
                    </Field>
                    <Field
                        id="arrived-thickness"
                        label="Thick (mm)"
                        error={form.errors.thickness}
                    >
                        <input
                            id="arrived-thickness"
                            inputMode="decimal"
                            required
                            value={form.data.thickness}
                            onChange={(event) =>
                                form.setData('thickness', event.target.value)
                            }
                            aria-invalid={!!form.errors.thickness}
                            className={inputClass}
                        />
                    </Field>
                </div>
            )}
            {!furniture && (
                <LocationField
                    id="arrived-location"
                    value={form.data.location}
                    onChange={(value) => form.setData('location', value)}
                    locations={locations}
                    error={form.errors.location}
                />
            )}
            {furniture && (
                <label className="flex items-start gap-3 text-sm">
                    <input
                        type="checkbox"
                        checked={form.data.checked}
                        onChange={(event) =>
                            form.setData('checked', event.target.checked)
                        }
                        className="mt-0.5 size-4 accent-neutral-900"
                    />
                    <span>
                        I checked it and it is not damaged.
                        {form.errors.checked && (
                            <span className="mt-1 block text-red-700">
                                {form.errors.checked}
                            </span>
                        )}
                    </span>
                </label>
            )}
        </FormDialog>
    );
}

/** A new arrival date, with why. Sales and the client hear both. */
export function DateDialog({
    preorder,
    name,
    onOpenChange,
}: {
    preorder: PreorderBrief;
    name: string;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        expected_at: preorder.expected_value ?? '',
        reason: '',
    });

    return (
        <FormDialog
            open
            onOpenChange={onOpenChange}
            title={`New date for ${name}`}
            description={
                preorder.expected
                    ? `It was promised for ${preorder.expected}. Sales and the client get the new date and your reason.`
                    : 'Sales and the client get the new date and your reason.'
            }
            confirm="Save new date"
            processing={form.processing}
            onSubmit={() =>
                form.submit(date(preorder.id), {
                    preserveScroll: true,
                    onSuccess: () => onOpenChange(false),
                })
            }
        >
            <Field
                id="preorder-date"
                label="New expected arrival"
                error={form.errors.expected_at}
            >
                <input
                    id="preorder-date"
                    type="date"
                    required
                    value={form.data.expected_at}
                    onChange={(event) =>
                        form.setData('expected_at', event.target.value)
                    }
                    aria-invalid={!!form.errors.expected_at}
                    className={inputClass}
                />
            </Field>
            <Field
                id="preorder-reason"
                label="Why is it late?"
                error={form.errors.reason}
            >
                <textarea
                    id="preorder-reason"
                    required
                    rows={3}
                    maxLength={500}
                    placeholder="The shipment missed its boat."
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                    aria-invalid={!!form.errors.reason}
                    className={cn(inputClass, 'h-auto py-2.5')}
                />
            </Field>
        </FormDialog>
    );
}
