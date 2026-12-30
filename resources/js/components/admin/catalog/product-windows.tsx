import { useForm } from '@inertiajs/react';
import { X } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    PriceFields,
    SelectField,
    SmallButton,
    TextAreaField,
    TextField,
} from '@/components/admin/catalog/fields';
import { archivedText } from '@/components/admin/catalog/list-parts';
import {
    photoError,
    photoFields,
    PhotosField,
    savedPhotos,
} from '@/components/staff/inventory-photos';
import { Gallery, History, PieceList } from '@/components/staff/inventory-view';
import { ViewDialog, ViewSection } from '@/components/staff/row-actions';
import { Facts, FormDialog } from '@/components/staff/supply-window';
import { Badge, labelClass, StaffButton } from '@/components/staff/ui';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { update } from '@/routes/admin/catalog/products';
import type {
    MaterialRow,
    OfferedOption,
    ProductChoices,
    ProductRow,
    VariantRow,
} from '@/types/catalog';
import type { StockPiece } from '@/types/supply';

/** The most size rows a stone has. The server checks the same number. */
const MOST_SIZES = 30;

const blankVariant: VariantRow = {
    id: null,
    size_id: '',
    thickness_id: '',
    price: '',
    unit: 'sqm',
};

/** The choices of a list, with one that is switched off only where it is used already. */
const offered = (options: OfferedOption[], ...has: string[]) =>
    options.filter((option) => !option.off || has.includes(option.value));

/** What furniture is sold per, and the unit it has now. */
export const furnitureUnits = (units: ProductChoices['units'], now: string) =>
    units.filter(({ value }) => ['pc', 'lot', now].includes(value));

/** Whether a stone or furniture is on the website. */
export function WebsiteBadge({ product }: { product: ProductRow }) {
    return (
        <Badge
            label={product.active ? 'On website' : 'Hidden'}
            tone={product.active ? 'green' : 'slate'}
        />
    );
}

/** Corrects a stone, or a piece of furniture that is made by Regray. */
export function EditProduct({
    product,
    choices,
    onOpenChange,
}: {
    product: ProductRow;
    choices: ProductChoices;
    onOpenChange: (open: boolean) => void;
}) {
    const { values } = product;
    const isStone = product.kind === 'stone';
    const form = useForm({ ...values, photos: savedPhotos(product.photos) });
    const { data } = form;
    const errors = form.errors as Partial<Record<string, string>>;
    // Returned furniture has no brand.
    const needsBrand = isStone || values.brand_id !== '';
    const changeSize = (index: number, changes: Partial<VariantRow>) =>
        form.setData(
            'variants',
            data.variants.map((row, at) =>
                at === index ? { ...row, ...changes } : row,
            ),
        );

    return (
        <FormDialog
            wide
            title={`Edit ${product.name}`}
            description="Correct what was entered."
            back="Cancel"
            confirm="Save changes"
            processing={form.processing}
            disabled={!form.isDirty || data.photos.items.length === 0}
            onOpenChange={onOpenChange}
            onSubmit={() => {
                form.transform(({ photos, ...current }) => ({
                    ...current,
                    ...photoFields(photos),
                }));
                form.submit(update(product.id), {
                    preserveScroll: true,
                    forceFormData: true,
                    onSuccess: unlessBlocked(() => onOpenChange(false)),
                });
            }}
        >
            <div className="grid items-start gap-x-3 gap-y-5 sm:grid-cols-2">
                <TextField
                    id="product-name"
                    label="Name"
                    value={data.name}
                    onChange={(name) => form.setData('name', name)}
                    error={errors.name}
                    required
                    max={150}
                />
                {isStone ? (
                    <SelectField
                        id="product-type"
                        label="Stone type"
                        value={data.stone_type_id}
                        options={offered(
                            choices.stone_types,
                            values.stone_type_id,
                        )}
                        onChange={(type) => form.setData('stone_type_id', type)}
                        error={errors.stone_type_id}
                        required
                    />
                ) : (
                    <SelectField
                        id="product-type"
                        label="Furniture type"
                        value={data.furniture_type_id}
                        options={offered(
                            choices.furniture_types,
                            values.furniture_type_id,
                        )}
                        onChange={(type) =>
                            form.setData('furniture_type_id', type)
                        }
                        error={errors.furniture_type_id}
                        required
                    />
                )}
                <SelectField
                    id="product-brand"
                    label="Brand"
                    value={data.brand_id}
                    options={offered(choices.brands, values.brand_id)}
                    onChange={(brand) => form.setData('brand_id', brand)}
                    error={errors.brand_id}
                    placeholder={needsBrand ? undefined : 'No brand'}
                    required={needsBrand}
                />
                {isStone ? (
                    <TextField
                        id="product-origin"
                        label="Origin"
                        value={data.origin}
                        onChange={(origin) => form.setData('origin', origin)}
                        error={errors.origin}
                        required
                        max={255}
                    />
                ) : (
                    <>
                        <SelectField
                            id="product-shape"
                            label="Table shape"
                            value={data.table_shape_option_id}
                            options={offered(
                                choices.shapes,
                                values.table_shape_option_id,
                            )}
                            onChange={(shape) =>
                                form.setData('table_shape_option_id', shape)
                            }
                            error={errors.table_shape_option_id}
                            placeholder="None"
                        />
                        <SelectField
                            id="product-base"
                            label="Table base design"
                            value={data.table_base_design_option_id}
                            options={offered(
                                choices.base_designs,
                                values.table_base_design_option_id,
                            )}
                            onChange={(base) =>
                                form.setData(
                                    'table_base_design_option_id',
                                    base,
                                )
                            }
                            error={errors.table_base_design_option_id}
                            placeholder="None"
                        />
                    </>
                )}
            </div>
            {!isStone && (
                <PriceFields
                    id="product"
                    price={data.price}
                    unit={data.unit}
                    units={furnitureUnits(choices.units, values.unit)}
                    onChange={(next) =>
                        form.setData((current) => ({ ...current, ...next }))
                    }
                    errors={errors}
                    hint="Clients never see the price. New quotations use it; old ones keep theirs."
                />
            )}
            <TextAreaField
                id="product-description"
                label="Description"
                value={data.description}
                onChange={(text) => form.setData('description', text)}
                error={errors.description}
                max={5000}
                tall
            />
            <PhotosField
                value={data.photos}
                onChange={(photos) => form.setData('photos', photos)}
                // The same as ProductCatalog::MOST_PHOTOS.
                max={13}
                error={photoError(errors)}
            />
            {isStone && (
                <>
                    <div className="flex flex-col items-start gap-2">
                        <h3 className={labelClass}>Sizes and prices</h3>
                        {data.variants.map((row, index) => (
                            <SizeRow
                                key={index}
                                index={index}
                                row={row}
                                saved={values.variants.find(
                                    (one) => one.id === row.id,
                                )}
                                choices={choices}
                                errors={errors}
                                onChange={(changes) =>
                                    changeSize(index, changes)
                                }
                                onRemove={
                                    data.variants.length > 1
                                        ? () =>
                                              form.setData(
                                                  'variants',
                                                  data.variants.filter(
                                                      (_, at) => at !== index,
                                                  ),
                                              )
                                        : undefined
                                }
                            />
                        ))}
                        {data.variants.length < MOST_SIZES && (
                            <StaffButton
                                variant="outline"
                                size="tap"
                                onClick={() =>
                                    form.setData('variants', [
                                        ...data.variants,
                                        blankVariant,
                                    ])
                                }
                            >
                                Add a size
                            </StaffButton>
                        )}
                    </div>
                    <TextField
                        id="product-size-note"
                        label="Size note"
                        value={data.size_note}
                        onChange={(note) => form.setData('size_note', note)}
                        error={errors.size_note}
                        max={100}
                    />
                </>
            )}
        </FormDialog>
    );
}

/** One size of a stone, with its price. */
function SizeRow({
    index,
    row,
    saved,
    choices,
    errors,
    onChange,
    onRemove,
}: {
    index: number;
    row: VariantRow;
    /** As it was when the window opened. */
    saved?: VariantRow;
    choices: ProductChoices;
    errors: Partial<Record<string, string>>;
    onChange: (changes: Partial<VariantRow>) => void;
    onRemove?: () => void;
}) {
    return (
        <div
            role="group"
            aria-label={`Size ${index + 1}`}
            className="relative flex w-full flex-col gap-3 rounded-md border border-neutral-200 bg-neutral-50 p-4"
        >
            {onRemove && (
                <span className="absolute top-1 right-1">
                    <SmallButton
                        label={`Remove size ${index + 1}`}
                        onClick={onRemove}
                    >
                        <X aria-hidden={true} className="size-4" />
                    </SmallButton>
                </span>
            )}
            <div className="grid items-start gap-3 sm:grid-cols-2">
                <SelectField
                    id={`size-${index}`}
                    label="Size"
                    value={row.size_id}
                    options={offered(choices.sizes, saved?.size_id ?? '')}
                    onChange={(size_id) => onChange({ size_id })}
                    error={errors[`variants.${index}.size_id`]}
                    placeholder="No set size"
                />
                <SelectField
                    id={`thickness-${index}`}
                    label="Thickness"
                    value={row.thickness_id}
                    options={offered(
                        choices.thicknesses,
                        saved?.thickness_id ?? '',
                    )}
                    onChange={(thickness_id) => onChange({ thickness_id })}
                    error={errors[`variants.${index}.thickness_id`]}
                    placeholder={
                        row.size_id ? 'Choose a thickness' : 'Any thickness'
                    }
                />
            </div>
            <PriceFields
                id={`size-${index}`}
                price={row.price}
                unit={row.unit}
                units={choices.units}
                onChange={onChange}
                errors={{
                    price: errors[`variants.${index}.price`],
                    unit: errors[`variants.${index}.unit`],
                }}
                hint="Clients never see the price. New quotations use it; old ones keep theirs."
            />
        </div>
    );
}

type ViewProps = {
    onOpenChange: (open: boolean) => void;
};

const byTime = (row: ProductRow | MaterialRow) =>
    [...row.price_history, ...(row.stock?.history ?? [])].sort(
        (a, b) => b.at - a.at,
    );

const factsOf = (row: ProductRow | MaterialRow, names: string[]) =>
    (row.stock?.facts ?? []).filter(([label]) => names.includes(label));

/** A stone or a piece of furniture with its prices, pieces and history. */
export function ViewProduct({
    product,
    pieceMenu,
    onOpenChange,
}: ViewProps & {
    product: ProductRow;
    /** The three dots of a stone's piece. */
    pieceMenu: (piece: StockPiece) => ReactNode;
}) {
    const isStone = product.kind === 'stone';
    const about = [
        product.detail,
        product.brand,
        product.origin && `from ${product.origin}`,
    ];

    return (
        <ViewDialog
            open
            onOpenChange={onOpenChange}
            title={product.name}
            badge={<WebsiteBadge product={product} />}
            description={about.filter(Boolean).join(', ')}
            footer={<CloseButton onOpenChange={onOpenChange} />}
        >
            <Gallery
                whole={!isStone}
                photos={product.photos}
                name={product.name}
            />
            <ViewSection title="Details">
                <Facts
                    items={[
                        ['Type', product.kind_label],
                        ['In stock', product.stock_label],
                        ...(isStone
                            ? []
                            : factsOf(product, [
                                  'Size',
                                  'Condition',
                                  'Returned from',
                              ])),
                        ...(product.prices.length > 0
                            ? product.prices
                            : [['Price', 'No price yet'] as [string, string]]),
                    ]}
                />
            </ViewSection>
            {product.values.description && (
                <ViewSection title="Description">
                    <p className="break-words whitespace-pre-line">
                        {product.values.description}
                    </p>
                </ViewSection>
            )}
            {isStone && product.stock && (
                <ViewSection title="Each piece">
                    <PieceList row={product.stock} actions={pieceMenu} />
                </ViewSection>
            )}
            <History history={byTime(product)} />
        </ViewDialog>
    );
}

/** A material with its stock and history. */
export function ViewMaterial({
    material,
    badge,
    onOpenChange,
}: ViewProps & { material: MaterialRow; badge: ReactNode }) {
    const history = byTime(material);
    const counted = history.find((entry) => entry.title.startsWith('Adjusted'));
    const facts = factsOf(material, [
        'Out on projects',
        'Low-stock level',
    ]).filter(([label, value]) => label !== 'Out on projects' || value !== '0');

    return (
        <ViewDialog
            open
            onOpenChange={onOpenChange}
            title={material.name}
            badge={badge}
            description="Material"
            footer={<CloseButton onOpenChange={onOpenChange} />}
        >
            <ViewSection title="Details">
                <Facts
                    items={[
                        ['In stock', material.stock_label],
                        ...facts,
                        ...(counted
                            ? [['Last count', counted.when] as [string, string]]
                            : []),
                    ]}
                />
            </ViewSection>
            <History history={history} />
        </ViewDialog>
    );
}

/** An archived item, with the way back. */
export function ViewArchived({
    product,
    onRestore,
    onOpenChange,
}: ViewProps & { product: ProductRow | MaterialRow; onRestore: () => void }) {
    return (
        <ViewDialog
            open
            onOpenChange={onOpenChange}
            title={product.name}
            badge={<Badge label="Archived" tone="slate" />}
            description={archivedText(product)}
            footer={
                <>
                    <CloseButton onOpenChange={onOpenChange} />
                    <StaffButton onClick={onRestore}>Restore</StaffButton>
                </>
            }
        >
            <ViewSection title="Details">
                <Facts items={[['When restored', 'Back on this page']]} />
            </ViewSection>
            <History
                history={[
                    {
                        id: 'archived',
                        title: 'Archived',
                        text: null,
                        by: product.archived_by,
                        when: product.archived ?? '',
                        at: 0,
                    },
                ]}
            />
        </ViewDialog>
    );
}

function CloseButton({ onOpenChange }: ViewProps) {
    return (
        <StaffButton variant="outline" onClick={() => onOpenChange(false)}>
            Close
        </StaffButton>
    );
}
