import { useForm } from '@inertiajs/react';
import {
    CatalogDrawer,
    DrawerSection,
} from '@/components/admin/catalog/drawer';
import type { DrawerMode } from '@/components/admin/catalog/drawer';
import {
    GalleryField,
    ImageField,
    RowsField,
    SelectField,
    SlugField,
    SwitchField,
    TextAreaField,
    TextField,
} from '@/components/admin/catalog/fields';
import { Select } from '@/components/staff/select';
import { FieldError } from '@/components/staff/ui';
import { store, update } from '@/routes/admin/catalog/products';
import type {
    ProductChoices,
    ProductRow,
    ProductValues,
    VariantRow,
} from '@/types/catalog';

const empty: ProductValues = {
    kind: 'stone',
    name: '',
    brand_id: '',
    description: '',
    stone_type_id: '',
    origin: '',
    size_note: '',
    variants: [],
    furniture_type_id: '',
    table_shape_option_id: '',
    table_base_design_option_id: '',
    is_active: true,
};

type Form = ProductValues & {
    thumbnail: File | null;
    gallery: number[];
    new_gallery: File[];
};

/**
 * Adds, shows or edits a stone or a piece of furniture. Returned furniture
 * is added by Supply Operations, so a new piece here is made by Regray.
 */
export function ProductDrawer({
    mode,
    product,
    choices,
    onClose,
    onEdit,
}: {
    mode: DrawerMode;
    product: ProductRow | null;
    choices: ProductChoices;
    onClose: () => void;
    onEdit: () => void;
}) {
    const form = useForm<Form>({
        ...(product?.values ?? empty),
        thumbnail: null,
        gallery: product?.gallery.map((image) => image.id) ?? [],
        new_gallery: [],
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const isStone = form.data.kind === 'stone';
    // Returned furniture has no brand.
    const needsBrand = product === null || isStone || product.brand !== null;

    return (
        <CatalogDrawer
            open
            mode={mode}
            title={product === null ? 'Add a product' : product.name}
            description={
                product?.needs_check
                    ? 'Added by Supply Operations. It stays off the website until it is checked.'
                    : undefined
            }
            processing={form.processing}
            onClose={onClose}
            onEdit={onEdit}
            onSubmit={() =>
                form.submit(product === null ? store() : update(product.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <DrawerSection title="Identity">
                <TextField
                    id="product-name"
                    label="Name"
                    value={form.data.name}
                    onChange={(name) => form.setData('name', name)}
                    error={errors.name}
                    required
                    max={150}
                />
                <SlugField slug={product?.slug ?? null} />
                <SelectField
                    id="product-brand"
                    label="Brand"
                    value={form.data.brand_id}
                    options={choices.brands}
                    onChange={(brand) => form.setData('brand_id', brand)}
                    error={errors.brand_id}
                    placeholder={needsBrand ? 'Choose a brand' : 'No brand'}
                    required={needsBrand}
                />
                <SelectField
                    id="product-kind"
                    label="Kind"
                    value={form.data.kind}
                    options={[
                        { value: 'stone', label: 'Stone' },
                        { value: 'furniture', label: 'Furniture' },
                    ]}
                    onChange={(kind) => form.setData('kind', kind)}
                    error={errors.kind}
                    hint={
                        product === null
                            ? 'It stays once the product is added.'
                            : undefined
                    }
                    disabled={product !== null}
                />
                {isStone ? (
                    <SelectField
                        id="product-stone-type"
                        label="Stone type"
                        value={form.data.stone_type_id}
                        options={choices.stone_types}
                        onChange={(type) => form.setData('stone_type_id', type)}
                        error={errors.stone_type_id}
                        placeholder="Choose a stone type"
                        required
                    />
                ) : (
                    <SelectField
                        id="product-furniture-type"
                        label="Furniture type"
                        value={form.data.furniture_type_id}
                        options={choices.furniture_types}
                        onChange={(type) =>
                            form.setData('furniture_type_id', type)
                        }
                        error={errors.furniture_type_id}
                        placeholder="Choose a furniture type"
                        required
                    />
                )}
            </DrawerSection>

            <DrawerSection title="Images">
                <ImageField
                    label="Thumbnail"
                    current={product?.thumbnail ?? null}
                    file={form.data.thumbnail}
                    onChange={(file) => form.setData('thumbnail', file)}
                    error={errors.thumbnail}
                    hint="Its card on the website and the first picture of its page."
                />
                <GalleryField
                    label="Gallery"
                    saved={product?.gallery ?? []}
                    keep={form.data.gallery}
                    onKeep={(keep) => form.setData('gallery', keep)}
                    files={form.data.new_gallery}
                    onFiles={(files) => form.setData('new_gallery', files)}
                    error={
                        errors.gallery ??
                        errors.new_gallery ??
                        Object.entries(errors).find(([key]) =>
                            key.startsWith('new_gallery.'),
                        )?.[1]
                    }
                />
            </DrawerSection>

            <DrawerSection title="Details">
                <TextAreaField
                    id="product-description"
                    label="Description"
                    value={form.data.description}
                    onChange={(description) =>
                        form.setData('description', description)
                    }
                    error={errors.description}
                    max={5000}
                    hint={
                        isStone
                            ? 'Left empty, its page shows its stone type’s description.'
                            : undefined
                    }
                />
                {isStone ? (
                    <>
                        <TextField
                            id="product-origin"
                            label="Origin"
                            value={form.data.origin}
                            onChange={(origin) =>
                                form.setData('origin', origin)
                            }
                            error={errors.origin}
                            required
                            max={255}
                            hint="Where the stone is from, such as Brazil."
                        />
                        <TextField
                            id="product-size-note"
                            label="Size note"
                            value={form.data.size_note}
                            onChange={(note) => form.setData('size_note', note)}
                            error={errors.size_note}
                            max={100}
                            hint="For a stone without set sizes, such as Diameter 15–40 cm."
                        />
                        <RowsField<VariantRow>
                            label="Size rows"
                            rows={form.data.variants}
                            onChange={(rows) => form.setData('variants', rows)}
                            blank={() => ({
                                id: null,
                                size_id: '',
                                thickness_id: '',
                                used: false,
                            })}
                            addLabel="Add a size"
                            max={30}
                            hint="What the inquiry form lists on its stone row. A size comes with a thickness; a row without a size means no set size. A row with prices or stock stays when it is taken off."
                            render={(row, change, index) => (
                                <>
                                    <span className="flex min-w-0 flex-1 flex-col gap-1">
                                        <Select
                                            aria-label={`Size of row ${index + 1}`}
                                            value={row.size_id}
                                            onChange={(event) =>
                                                change({
                                                    ...row,
                                                    size_id: event.target.value,
                                                })
                                            }
                                        >
                                            <option value="">
                                                No set size
                                            </option>
                                            {choices.sizes.map((size) => (
                                                <option
                                                    key={size.value}
                                                    value={size.value}
                                                >
                                                    {size.label}
                                                </option>
                                            ))}
                                        </Select>
                                        <FieldError
                                            message={
                                                errors[
                                                    `variants.${index}.size_id`
                                                ]
                                            }
                                        />
                                    </span>
                                    <span className="flex min-w-0 flex-1 flex-col gap-1">
                                        <Select
                                            aria-label={`Thickness of row ${index + 1}`}
                                            value={row.thickness_id}
                                            onChange={(event) =>
                                                change({
                                                    ...row,
                                                    thickness_id:
                                                        event.target.value,
                                                })
                                            }
                                        >
                                            <option value="">
                                                {row.size_id
                                                    ? 'Choose a thickness'
                                                    : 'Any thickness'}
                                            </option>
                                            {choices.thicknesses.map(
                                                (thickness) => (
                                                    <option
                                                        key={thickness.value}
                                                        value={thickness.value}
                                                    >
                                                        {thickness.label}
                                                    </option>
                                                ),
                                            )}
                                        </Select>
                                        <FieldError
                                            message={
                                                errors[
                                                    `variants.${index}.thickness_id`
                                                ]
                                            }
                                        />
                                    </span>
                                </>
                            )}
                        />
                    </>
                ) : (
                    <>
                        <SelectField
                            id="product-shape"
                            label="Table shape"
                            value={form.data.table_shape_option_id}
                            options={choices.shapes}
                            onChange={(shape) =>
                                form.setData('table_shape_option_id', shape)
                            }
                            error={errors.table_shape_option_id}
                            placeholder="None"
                            hint="From the choices its service offers."
                        />
                        <SelectField
                            id="product-base"
                            label="Table base design"
                            value={form.data.table_base_design_option_id}
                            options={choices.base_designs}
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
            </DrawerSection>

            <DrawerSection title="Display">
                <SwitchField
                    id="product-active"
                    label="On the website"
                    hint={
                        product?.needs_check
                            ? 'It goes on the website once it is checked.'
                            : 'Visitors see if it is in stock, but not its price.'
                    }
                    checked={form.data.is_active && !product?.needs_check}
                    onChange={(on) => form.setData('is_active', on)}
                    error={errors.is_active}
                    disabled={product?.needs_check}
                />
            </DrawerSection>
        </CatalogDrawer>
    );
}
