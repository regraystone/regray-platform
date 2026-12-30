import { useForm } from '@inertiajs/react';
import { Armchair, ChevronRight, Gem, PackagePlus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { PriceFields } from '@/components/admin/catalog/fields';
import { Options } from '@/components/staff/inquiry-table';
import {
    noPhotos,
    photoError,
    photoFields,
    PhotosField,
    savedPhotos,
} from '@/components/staff/inventory-photos';
import { Select } from '@/components/staff/select';
import {
    AmountField,
    Choice,
    FormDialog,
    Next,
    Question,
    ReasonField,
    SlabFields,
} from '@/components/staff/supply-window';
import {
    dialogClass,
    dialogTitleClass,
    Field,
    inputClass,
    labelClass,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { cn } from '@/lib/utils';
import { details } from '@/routes/supply/inventory';
import {
    store as storeFurniture,
    update as updateFurniture,
} from '@/routes/supply/inventory/furniture';
import { store as storeMaterial } from '@/routes/supply/inventory/materials';
import { store as storeStone } from '@/routes/supply/inventory/stones';
import type { Option } from '@/types/marketing';
import type {
    FurnitureEdit,
    InventoryChoices,
    SlabChoices,
    StockPiece,
    StoneDetails,
} from '@/types/supply';

type OnOpenChange = (open: boolean) => void;

type Errors = Record<string, string | undefined>;

const isFilled = (...values: string[]) =>
    values.every((value) => value.trim() !== '');

const isAmount = (...values: string[]) =>
    values.every((value) => Number(value) > 0);

/** The options with the one it has now, which may be off the list. */
const withCurrent = (options: Option[], value: string, label: string) =>
    value === '' || options.some((option) => option.value === value)
        ? options
        : [{ value, label }, ...options];

const kinds = [
    {
        kind: 'stone',
        title: 'Stones',
        text: 'Marble, granite, quartzite and other stone',
        icon: Gem,
    },
    {
        kind: 'furniture',
        title: 'Furniture',
        text: 'A piece that was returned and can be sold again',
        icon: Armchair,
    },
    {
        kind: 'material',
        title: 'Materials',
        text: 'Adhesive, grout, cement, tools and the like',
        icon: PackagePlus,
    },
] as const;

/** What to add. Each one has its own form. */
export function AddItem({
    onChoose,
    onOpenChange,
}: {
    onChoose: (kind: 'stone' | 'furniture' | 'material') => void;
    onOpenChange: OnOpenChange;
}) {
    return (
        <Dialog open onOpenChange={onOpenChange}>
            <DialogContent
                className={cn(dialogClass, 'gap-0 p-0 sm:max-w-[520px]')}
            >
                <div className="border-b border-neutral-200 px-5 py-4 sm:px-6">
                    <DialogTitle className={dialogTitleClass}>
                        Add item
                    </DialogTitle>
                    <DialogDescription className="mt-1 text-sm text-quiet">
                        What do you want to add?
                    </DialogDescription>
                </div>
                <div className="flex flex-col gap-2.5 px-5 pt-5 pb-6 sm:px-6">
                    {kinds.map(({ kind, title, text, icon: Icon }) => (
                        <button
                            key={kind}
                            type="button"
                            onClick={() => onChoose(kind)}
                            className="flex cursor-pointer items-center gap-3.5 rounded-md border border-neutral-300 bg-white p-4 text-left outline-none hover:border-neutral-900 focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2"
                        >
                            <span className="grid size-12 shrink-0 place-items-center rounded-md bg-neutral-100">
                                <Icon aria-hidden={true} className="size-5" />
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block font-semibold">
                                    {title}
                                </span>
                                <span className="block text-[13px] text-quiet">
                                    {text}
                                </span>
                            </span>
                            <ChevronRight
                                aria-hidden={true}
                                className="size-4 shrink-0 text-quiet"
                            />
                        </button>
                    ))}
                </div>
            </DialogContent>
        </Dialog>
    );
}

function TextField({
    id,
    label,
    value,
    onChange,
    error,
    hint,
    placeholder,
    required = true,
    maxLength = 150,
    autoFocus = false,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    hint?: string;
    placeholder?: string;
    required?: boolean;
    maxLength?: number;
    autoFocus?: boolean;
}) {
    return (
        <Field id={id} label={label} error={error} hint={hint}>
            <input
                id={id}
                autoComplete="off"
                autoFocus={autoFocus}
                required={required}
                maxLength={maxLength}
                placeholder={placeholder}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={!!error}
                className={inputClass}
            />
        </Field>
    );
}

function SelectField({
    id,
    label,
    value,
    empty,
    options,
    onChange,
    error,
    required = true,
}: {
    id: string;
    label: string;
    value: string;
    /** What it says while nothing is chosen. */
    empty: string;
    options: Option[];
    onChange: (value: string) => void;
    error?: string;
    required?: boolean;
}) {
    return (
        <Field id={id} label={label} error={error}>
            <Select
                id={id}
                required={required}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={!!error}
            >
                <option value="">{empty}</option>
                <Options options={options} />
            </Select>
        </Field>
    );
}

/** Three sizes side by side. */
function SizeFields<Id extends string>({
    fields,
    data,
    errors,
    onChange,
}: {
    fields: [Id, string, string][];
    data: Record<Id, string>;
    errors: Errors;
    onChange: (id: Id, value: string) => void;
}) {
    return (
        <div className="grid grid-cols-3 items-start gap-3">
            {fields.map(([id, label, unit]) => (
                <AmountField
                    key={id}
                    id={`item-${id}`}
                    label={label}
                    unit={unit}
                    value={data[id]}
                    onChange={(value) => onChange(id, value)}
                    error={errors[id]}
                />
            ))}
        </div>
    );
}

/** Finished by the supplier, or still to be finished for its order. */
function FinishFields({
    finished,
    finish,
    finishes,
    errors,
    onChange,
}: {
    finished: boolean;
    finish: string;
    finishes: Option[];
    errors: Errors;
    onChange: (changes: { finished?: boolean; finish_id?: string }) => void;
}) {
    return (
        <Question label="Finish" error={errors.finish_id ?? errors.finished}>
            <Choice
                type="radio"
                name="finished"
                checked={finished}
                onChange={() => onChange({ finished: true })}
                title="Already finished"
                text="Choose the finish it came with."
            />
            <Choice
                type="radio"
                name="finished"
                checked={!finished}
                onChange={() => onChange({ finished: false })}
                title="Not finished yet"
                text="It gets the finish each order asks for."
            />
            {finished && (
                <div className="sm:col-span-2">
                    <Select
                        aria-label="Which finish"
                        aria-invalid={!!errors.finish_id}
                        required
                        value={finish}
                        onChange={(event) =>
                            onChange({ finish_id: event.target.value })
                        }
                    >
                        <option value="">Choose the finish</option>
                        <Options options={finishes} />
                    </Select>
                </div>
            )}
        </Question>
    );
}

const finishFields = (data: { finished: boolean; finish_id: string }) => ({
    finished: data.finished ? 1 : 0,
    finish_id: data.finished ? data.finish_id : '',
});

/** The name, type, brand and origin of a new stone. */
function StoneFields({
    data,
    errors,
    choices,
    onChange,
    autoFocus = false,
}: {
    data: StoneDetails;
    errors: Errors;
    choices: InventoryChoices;
    onChange: (changes: Partial<StoneDetails>) => void;
    autoFocus?: boolean;
}) {
    return (
        <div className="grid items-start gap-3 sm:grid-cols-2">
            <TextField
                id="stone-name"
                label="Name"
                autoFocus={autoFocus}
                value={data.name}
                onChange={(name) => onChange({ name })}
                error={errors.name}
            />
            <SelectField
                id="stone-type"
                label="Stone type"
                empty="Choose a type"
                value={data.stone_type_id}
                options={choices.stone_types}
                onChange={(stone_type_id) => onChange({ stone_type_id })}
                error={errors.stone_type_id}
            />
            <SelectField
                id="stone-brand"
                label="Brand"
                empty="Choose a brand"
                value={data.brand_id}
                options={choices.brands}
                onChange={(brand_id) => onChange({ brand_id })}
                error={errors.brand_id}
            />
            <TextField
                id="stone-origin"
                label="Origin"
                placeholder="Italy"
                value={data.origin}
                onChange={(origin) => onChange({ origin })}
                error={errors.origin}
            />
        </div>
    );
}

const isStone = (data: StoneDetails) =>
    isFilled(data.name, data.stone_type_id, data.brand_id, data.origin);

const linkClass =
    'cursor-pointer rounded-xs font-semibold text-neutral-950 underline underline-offset-4 outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2 pointer-coarse:py-3';

const PRICE_HINT = 'Clients never see the price. New quotations use it.';

/** Adds one stone. Each has its own label, number and photos. */
export function AddStone({
    choices,
    product = '',
    units,
    onBack,
    onOpenChange,
}: {
    choices: InventoryChoices;
    /** The stone it starts with. */
    product?: string;
    /** What a price can be per. Only the Administrator's page sets the price of a new stone. */
    units?: Option[];
    onBack: () => void;
    onOpenChange: OnOpenChange;
}) {
    const form = useForm({
        is_new: false,
        product_id: product,
        name: '',
        stone_type_id: '',
        brand_id: '',
        origin: '',
        /** Null while it numbers itself. */
        label: null as string | null,
        width: '',
        length: '',
        thickness: '',
        finished: true,
        finish_id: '',
        price: '',
        unit: 'sqm',
        photos: noPhotos,
        reason: '',
    });
    const [added, setAdded] = useState<string | null>(null);
    /** The list was opened again, so the keyboard goes back to it. */
    const [isBack, setIsBack] = useState(false);
    const message = useRef<HTMLDivElement>(null);
    const { data } = form;
    const errors: Errors = form.errors;
    const stone = choices.stones.find((one) => one.value === data.product_id);
    const finishesOf = (changed: typeof data) =>
        (changed.is_new
            ? choices.stone_types.find(
                  (type) => type.value === changed.stone_type_id,
              )
            : choices.stones.find((one) => one.value === changed.product_id)
        )?.finishes ?? [];
    const label =
        data.label ??
        (data.is_new
            ? data.name.trim() && `${data.name.trim()} I`
            : (stone?.next_label ?? ''));
    const isReady =
        (data.is_new ? isStone(data) : stone !== undefined) &&
        isFilled(label) &&
        isAmount(data.width, data.length, data.thickness) &&
        (!data.finished || data.finish_id !== '') &&
        data.photos.items.length > 0;

    useEffect(() => message.current?.focus(), [added]);

    /** A finish the stone does not come in is let go. */
    const change = (changes: Partial<typeof data>) =>
        form.setData((current) => {
            const next = { ...current, ...changes };

            return finishesOf(next).some(
                (finish) => finish.value === next.finish_id,
            )
                ? next
                : { ...next, finish_id: '' };
        });

    /** With `saved`, the window stays open for another one. */
    const submit = (saved?: () => void) => {
        form.transform((current) => ({
            ...(current.is_new
                ? {
                      new: 1,
                      name: current.name,
                      stone_type_id: current.stone_type_id,
                      brand_id: current.brand_id,
                      origin: current.origin,
                      ...(units && {
                          price: current.price,
                          unit: current.unit,
                      }),
                  }
                : { product_id: current.product_id }),
            label,
            width: current.width,
            length: current.length,
            thickness: current.thickness,
            ...finishFields(current),
            photos: photoFields(current.photos).photos,
            main: photoFields(current.photos).main,
            reason: current.reason,
        }));
        form.submit(storeStone(), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: (page) =>
                unlessBlocked(() => {
                    if (!saved) {
                        onOpenChange(false);

                        return;
                    }

                    const before = choices.stones.map((one) => one.value);
                    const fresh = (
                        (page.props.stock_choices ??
                            page.props.choices) as InventoryChoices
                    ).stones.filter((one) => !before.includes(one.value));
                    const created =
                        fresh.find((one) => one.label === data.name.trim()) ??
                        fresh[0];

                    form.setData((current) => ({
                        ...current,
                        is_new: false,
                        product_id: current.is_new
                            ? (created?.value ?? '')
                            : current.product_id,
                        name: '',
                        stone_type_id: '',
                        brand_id: '',
                        origin: '',
                        price: '',
                        label: null,
                        photos: noPhotos,
                        reason: '',
                    }));
                    setAdded(label);
                    saved();
                })(page),
        });
    };

    const labelField = (
        <TextField
            id="stone-label"
            label="Label"
            hint="Numbered for you. You can change it."
            value={label}
            onChange={(value) => change({ label: value })}
            error={errors.label}
        />
    );

    return (
        <FormDialog
            onOpenChange={onOpenChange}
            wide
            title="Add stone"
            description="Record what the supplier delivered."
            back={added === null ? 'Back' : 'Done'}
            onBack={added === null ? onBack : undefined}
            another={{
                label: 'Save and add another',
                onClick: submit,
            }}
            confirm="Add stone"
            processing={form.processing}
            disabled={!isReady}
            onSubmit={() => submit()}
        >
            {added !== null && (
                <div
                    ref={message}
                    role="status"
                    tabIndex={-1}
                    className="rounded-md border border-emerald-200 bg-emerald-50 px-3.5 py-3 text-sm outline-none"
                >
                    <p className="font-semibold break-words">
                        {added} was added.
                    </p>
                    <p>
                        The stone, size and finish are kept. Add the photos of
                        the next stone.
                    </p>
                </div>
            )}
            {data.is_new ? (
                <>
                    <div className="flex flex-col gap-3 rounded-md border border-neutral-200 bg-neutral-50 p-4">
                        <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                            <h3 className={labelClass}>New stone</h3>
                            <button
                                type="button"
                                onClick={() => {
                                    setIsBack(true);
                                    change({ is_new: false });
                                }}
                                className={cn(linkClass, 'text-[13px]')}
                            >
                                Choose from the list instead
                            </button>
                        </div>
                        <StoneFields
                            autoFocus
                            data={data}
                            errors={errors}
                            choices={choices}
                            onChange={change}
                        />
                        <p className="text-[13px] text-quiet">
                            It shows on the website right away.
                        </p>
                    </div>
                    {labelField}
                </>
            ) : (
                <div className="grid items-start gap-x-3 gap-y-5 sm:grid-cols-2">
                    <Field
                        id="stone-product"
                        label="Stone"
                        error={errors.product_id}
                    >
                        <Select
                            id="stone-product"
                            required
                            autoFocus={isBack}
                            value={stone ? data.product_id : ''}
                            onChange={(event) =>
                                change({ product_id: event.target.value })
                            }
                            aria-invalid={!!errors.product_id}
                        >
                            <option value="">Choose a stone</option>
                            <Options options={choices.stones} />
                        </Select>
                        <p className="text-[13px] text-quiet">
                            Not in the list?{' '}
                            <button
                                type="button"
                                onClick={() => change({ is_new: true })}
                                className={linkClass}
                            >
                                Add a new stone
                            </button>
                        </p>
                    </Field>
                    {labelField}
                </div>
            )}
            <SlabFields
                data={data}
                choices={choices}
                errors={errors}
                onChange={change}
            />
            <FinishFields
                finished={data.finished}
                finish={data.finish_id}
                finishes={finishesOf(data)}
                errors={errors}
                onChange={change}
            />
            {data.is_new && units && (
                <PriceFields
                    id="stone"
                    price={data.price}
                    unit={data.unit}
                    units={units}
                    onChange={change}
                    errors={errors}
                    hint={PRICE_HINT}
                />
            )}
            <PhotosField
                // The next stone starts without the messages of the last one.
                key={added}
                value={data.photos}
                onChange={(photos) => change({ photos })}
                error={photoError(errors)}
            />
            <NoteField
                placeholder="December shipment"
                value={data.reason}
                onChange={(reason) => change({ reason })}
                error={errors.reason}
            />
            <Next>
                {!data.is_new && stone
                    ? `Its number will be ${stone.next_code}.`
                    : 'It gets its own number.'}{' '}
                Stones of the same size and finish are counted together.
            </Next>
        </FormDialog>
    );
}

function NoteField(props: {
    placeholder: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    return (
        <TextField
            id="item-reason"
            label="Note (optional)"
            required={false}
            maxLength={500}
            {...props}
        />
    );
}

/** Corrects one stone entered with the wrong label, size, finish or photos. */
export function EditDetails({
    piece,
    name,
    finishes,
    choices,
    onOpenChange,
}: {
    piece: StockPiece;
    /** The stone it is a piece of. */
    name: string;
    finishes: Option[];
    choices: SlabChoices;
    onOpenChange: OnOpenChange;
}) {
    const form = useForm({
        label: piece.label,
        width: piece.width,
        length: piece.length,
        thickness: piece.thickness,
        finished: piece.finished,
        finish_id: piece.finish_id,
        photos: savedPhotos(piece.photos),
    });
    const { data } = form;
    const errors: Errors = form.errors;
    const offered = withCurrent(
        finishes,
        piece.finish_id,
        piece.finish ?? 'As it is',
    );

    return (
        <FormDialog
            onOpenChange={onOpenChange}
            title="Edit details"
            description={[piece.code, name].filter(Boolean).join(', ')}
            confirm="Save details"
            processing={form.processing}
            disabled={
                !form.isDirty ||
                !isFilled(data.label) ||
                !isAmount(data.width, data.length, data.thickness) ||
                (data.finished && data.finish_id === '') ||
                data.photos.items.length === 0
            }
            onSubmit={() => {
                form.transform(({ photos, ...current }) => ({
                    ...current,
                    ...finishFields(current),
                    ...photoFields(photos),
                }));
                form.submit(details(piece.id), {
                    preserveScroll: true,
                    forceFormData: true,
                    onSuccess: unlessBlocked(() => onOpenChange(false)),
                });
            }}
        >
            <TextField
                id="stone-label"
                label="Label"
                value={data.label}
                onChange={(value) => form.setData('label', value)}
                error={errors.label}
            />
            <SlabFields
                data={data}
                now={piece}
                choices={choices}
                errors={errors}
                onChange={(changes) =>
                    form.setData((current) => ({ ...current, ...changes }))
                }
            />
            <FinishFields
                finished={data.finished}
                finish={data.finish_id}
                finishes={offered}
                errors={errors}
                onChange={(changes) =>
                    form.setData((current) => ({ ...current, ...changes }))
                }
            />
            <PhotosField
                value={data.photos}
                onChange={(photos) => form.setData('photos', photos)}
                error={photoError(errors)}
            />
        </FormDialog>
    );
}

const furnitureSize: ['width' | 'length' | 'height', string, string][] = [
    ['width', 'Width', 'cm'],
    ['length', 'Length', 'cm'],
    ['height', 'Height', 'cm'],
];

const noOrder = { value: 'none', label: 'No order in the system' };

/** Adds a piece that came back from an order, or corrects one. */
export function FurnitureForm({
    piece,
    furniture,
    choices,
    pricing,
    onBack,
    onOpenChange,
}: {
    /** The one to correct. Left out, it adds one. */
    piece?: StockPiece;
    furniture?: FurnitureEdit;
    choices: InventoryChoices;
    /** Its price now, and what it can be per. Only on the Administrator's page. */
    pricing?: { price: string; unit: string; units: Option[] };
    onBack?: () => void;
    onOpenChange: OnOpenChange;
}) {
    const form = useForm({
        name: furniture?.name ?? '',
        furniture_type_id: furniture?.furniture_type_id ?? '',
        // A new one starts without a choice, so "no order" is never by accident.
        inquiry_id: furniture ? furniture.inquiry_id || noOrder.value : '',
        condition: furniture?.condition ?? 'good',
        condition_note: furniture?.condition_note ?? '',
        width: furniture?.width ?? '',
        length: furniture?.length ?? '',
        height: furniture?.height ?? '',
        description: furniture?.description ?? '',
        price: pricing?.price ?? '',
        unit: pricing?.unit ?? '',
        photos: piece ? savedPhotos(piece.photos) : noPhotos,
    });
    const { data } = form;
    const errors: Errors = form.errors;
    const hasMarks = data.condition === 'marks';

    return (
        <FormDialog
            onOpenChange={onOpenChange}
            wide
            title={
                furniture ? `Edit ${furniture.name}` : 'Add returned furniture'
            }
            description={
                furniture
                    ? 'Correct what was entered.'
                    : 'Record a piece that came back and can be sold again.'
            }
            back={furniture && pricing ? 'Cancel' : 'Back'}
            onBack={onBack}
            confirm={furniture ? 'Save changes' : 'Add to inventory'}
            processing={form.processing}
            disabled={
                !form.isDirty ||
                !isFilled(data.name, data.furniture_type_id, data.inquiry_id) ||
                (hasMarks && !isFilled(data.condition_note)) ||
                !isAmount(data.width, data.length, data.height) ||
                data.photos.items.length === 0
            }
            onSubmit={() => {
                form.transform(({ photos, price, unit, ...current }) => ({
                    ...current,
                    ...(pricing && { price, unit }),
                    inquiry_id:
                        current.inquiry_id === noOrder.value
                            ? ''
                            : current.inquiry_id,
                    condition_note: hasMarks ? current.condition_note : '',
                    ...photoFields(photos),
                }));
                form.submit(
                    piece ? updateFurniture(piece.id) : storeFurniture(),
                    {
                        preserveScroll: true,
                        forceFormData: true,
                        onSuccess: unlessBlocked(() => onOpenChange(false)),
                    },
                );
            }}
        >
            <div className="grid items-start gap-x-3 gap-y-5 sm:grid-cols-2">
                <TextField
                    id="furniture-name"
                    label="Name"
                    value={data.name}
                    onChange={(value) => form.setData('name', value)}
                    error={errors.name}
                />
                <SelectField
                    id="furniture-type"
                    label="Furniture type"
                    empty="Choose a type"
                    value={data.furniture_type_id}
                    options={withCurrent(
                        choices.furniture_types,
                        furniture?.furniture_type_id ?? '',
                        furniture?.furniture_type ?? '',
                    )}
                    onChange={(value) =>
                        form.setData('furniture_type_id', value)
                    }
                    error={errors.furniture_type_id}
                />
            </div>
            <SelectField
                id="furniture-inquiry"
                label="Returned from"
                empty="Choose the order"
                value={data.inquiry_id}
                options={[...choices.returned_from, noOrder]}
                onChange={(value) => form.setData('inquiry_id', value)}
                error={errors.inquiry_id}
            />
            <Question label="Condition" error={errors.condition}>
                <Choice
                    type="radio"
                    name="condition"
                    checked={!hasMarks}
                    onChange={() => form.setData('condition', 'good')}
                    title="Good as new"
                    text="No marks or damage."
                />
                <Choice
                    type="radio"
                    name="condition"
                    checked={hasMarks}
                    onChange={() => form.setData('condition', 'marks')}
                    title="Has marks"
                    text="Can be sold. Say what the marks are."
                />
            </Question>
            {hasMarks && (
                <ReasonField
                    id="furniture-marks"
                    label="What the marks are"
                    placeholder="A small scratch on one leg."
                    value={data.condition_note}
                    onChange={(value) => form.setData('condition_note', value)}
                    error={errors.condition_note}
                />
            )}
            <SizeFields
                fields={furnitureSize}
                data={data}
                errors={errors}
                onChange={(id, value) => form.setData(id, value)}
            />
            {pricing && (
                <PriceFields
                    id="furniture"
                    price={data.price}
                    unit={data.unit}
                    units={pricing.units}
                    onChange={(next) =>
                        form.setData((current) => ({ ...current, ...next }))
                    }
                    errors={errors}
                    hint={PRICE_HINT}
                />
            )}
            <Field
                id="furniture-description"
                label="Description (optional)"
                error={errors.description}
            >
                <textarea
                    id="furniture-description"
                    rows={3}
                    value={data.description}
                    onChange={(event) =>
                        form.setData('description', event.target.value)
                    }
                    aria-invalid={!!errors.description}
                    className={cn(inputClass, 'h-auto py-2.5')}
                />
            </Field>
            <PhotosField
                value={data.photos}
                onChange={(photos) => form.setData('photos', photos)}
                error={photoError(errors)}
            />
            {!furniture && (
                <Next>
                    The piece gets its own number. It shows on the website right
                    away.
                </Next>
            )}
        </FormDialog>
    );
}

/** Adds adhesive, grout, tools and other materials, counted by quantity. */
export function AddMaterial({
    materials,
    onBack,
    onOpenChange,
}: {
    materials: Option[];
    onBack: () => void;
    onOpenChange: OnOpenChange;
}) {
    const form = useForm({
        product_id: '',
        name: '',
        low_stock_level: '',
        quantity: '',
        reason: '',
    });
    const { data, setData, errors } = form;
    const isNew = data.product_id === '';

    return (
        <FormDialog
            onOpenChange={onOpenChange}
            wide
            title="Add materials"
            description="Record what the supplier delivered."
            onBack={onBack}
            confirm="Add to inventory"
            processing={form.processing}
            disabled={
                !isAmount(data.quantity) || (isNew && !isFilled(data.name))
            }
            onSubmit={() => {
                form.transform(
                    ({ product_id, name, low_stock_level, ...rest }) => ({
                        ...rest,
                        ...(isNew ? { name, low_stock_level } : { product_id }),
                    }),
                );
                form.submit(storeMaterial(), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(() => onOpenChange(false)),
                });
            }}
        >
            <SelectField
                id="material-product"
                label="Material"
                empty="A new material"
                required={false}
                value={data.product_id}
                options={materials}
                onChange={(value) => setData('product_id', value)}
                error={errors.product_id}
            />
            {isNew && (
                <div className="grid items-start gap-x-3 gap-y-5 sm:grid-cols-[minmax(0,1fr)_140px]">
                    <TextField
                        id="material-name"
                        label="Name, with how it is sold"
                        placeholder="Stone adhesive, 20 kg bag"
                        value={data.name}
                        onChange={(value) => setData('name', value)}
                        error={errors.name}
                    />
                    <AmountField
                        id="material-level"
                        label="Low-stock level"
                        required={false}
                        value={data.low_stock_level}
                        onChange={(value) => setData('low_stock_level', value)}
                        error={errors.low_stock_level}
                    />
                </div>
            )}
            <div className="grid gap-3 sm:grid-cols-2">
                <AmountField
                    id="material-quantity"
                    label="How much"
                    value={data.quantity}
                    onChange={(value) => setData('quantity', value)}
                    error={errors.quantity}
                />
            </div>
            <NoteField
                placeholder="Bought for the month"
                value={data.reason}
                onChange={(value) => setData('reason', value)}
                error={errors.reason}
            />
            <Next>It is added to what is already in stock.</Next>
        </FormDialog>
    );
}
