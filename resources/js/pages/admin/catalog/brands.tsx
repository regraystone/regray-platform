import { Head, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useListFilters } from '@/components/admin/ui';
import { CardGrid, CatalogCard } from '@/components/admin/catalog/card';
import {
    CatalogDrawer,
    DrawerSection,
} from '@/components/admin/catalog/drawer';
import type { DrawerMode } from '@/components/admin/catalog/drawer';
import {
    ImageField,
    RowInput,
    RowsField,
    SlugField,
    SwitchField,
    TextAreaField,
    TextField,
    useDrawer,
} from '@/components/admin/catalog/fields';
import {
    FilterSelect,
    ListToolbar,
    RowActions,
    RowSwitch,
    useArchive,
} from '@/components/admin/catalog/list-parts';
import { CatalogHead, catalogCrumbs } from '@/components/admin/catalog/nav';
import { Select } from '@/components/staff/select';
import { Badge, FieldError, StaffButton } from '@/components/staff/ui';
import { brands as brandsPage } from '@/routes/admin/catalog';
import {
    archive,
    store,
    switchMethod,
    update,
} from '@/routes/admin/catalog/brands';
import type { BrandCard, BrandValues, Option } from '@/types/catalog';

type Props = {
    filters: { q: string; status: string | null };
    platforms: Option[];
    brands: BrandCard[];
};

/** The brands shown across the website, a card each. */
export default function Brands({ filters, platforms, brands }: Props) {
    const { search, find, apply } = useListFilters(brandsPage().url, filters);
    const drawer = useDrawer<BrandCard>();
    const archiving = useArchive();

    return (
        <>
            <Head title="Brands" />
            <CatalogHead
                title="Brands"
                section="brands"
                action={
                    <StaffButton onClick={drawer.add}>
                        <Plus aria-hidden={true} className="size-4" />
                        Add brand
                    </StaffButton>
                }
            >
                The brands shown across the website, in their order there.
            </CatalogHead>

            <div className="flex flex-col gap-4">
                <ListToolbar
                    id="brand-search"
                    label="Search by name"
                    search={search}
                    onSearch={find}
                >
                    <FilterSelect
                        id="brand-status"
                        label="Status"
                        all="All statuses"
                        value={filters.status}
                        options={[
                            { value: 'active', label: 'On website' },
                            { value: 'inactive', label: 'Hidden' },
                        ]}
                        onChange={(status) => apply({ status })}
                    />
                </ListToolbar>

                <CardGrid
                    empty={
                        brands.length > 0
                            ? null
                            : filters.q || filters.status
                              ? 'No brand matches. Try another name.'
                              : 'No brands yet. Add the first one.'
                    }
                >
                    {brands.map((brand) => (
                        <CatalogCard
                            key={brand.id}
                            image={brand.logo}
                            contain
                            title={brand.name}
                            lines={[brand.tagline, brand.products].filter(
                                Boolean,
                            )}
                            badge={
                                <Badge
                                    label={
                                        brand.active ? 'On website' : 'Hidden'
                                    }
                                    tone={brand.active ? 'green' : 'slate'}
                                />
                            }
                            toggle={
                                <RowSwitch
                                    name={brand.name}
                                    on={brand.active}
                                    route={switchMethod(brand.id)}
                                />
                            }
                            actions={
                                <RowActions
                                    name={brand.name}
                                    onView={() => drawer.view(brand)}
                                    onEdit={() => drawer.edit(brand)}
                                    onArchive={() =>
                                        archiving.ask(
                                            brand.name,
                                            archive(brand.id),
                                        )
                                    }
                                />
                            }
                        />
                    ))}
                </CardGrid>
            </div>

            {drawer.state && (
                <BrandDrawer
                    key={drawer.state.item?.id ?? 'new'}
                    mode={drawer.state.mode}
                    brand={drawer.state.item}
                    platforms={platforms}
                    onClose={drawer.close}
                    onEdit={drawer.toEdit}
                />
            )}
            {archiving.dialog}
        </>
    );
}

const empty: BrandValues = {
    name: '',
    tagline: '',
    website_url: '',
    description: '',
    facts: [],
    makes: [],
    socials: [],
    is_active: true,
    sort_order: '',
};

type Form = BrandValues & {
    logo: File | null;
    cover: File | null;
    remove_cover: boolean;
};

function BrandDrawer({
    mode,
    brand,
    platforms,
    onClose,
    onEdit,
}: {
    mode: DrawerMode;
    brand: BrandCard | null;
    platforms: Option[];
    onClose: () => void;
    onEdit: () => void;
}) {
    const form = useForm<Form>({
        ...(brand?.values ?? empty),
        logo: null,
        cover: null,
        remove_cover: false,
    });
    const errors = form.errors as Partial<Record<string, string>>;

    return (
        <CatalogDrawer
            open
            mode={mode}
            title={brand === null ? 'Add a brand' : brand.name}
            processing={form.processing}
            onClose={onClose}
            onEdit={onEdit}
            onSubmit={() =>
                form.submit(brand === null ? store() : update(brand.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <DrawerSection title="Identity">
                <TextField
                    id="brand-name"
                    label="Name"
                    value={form.data.name}
                    onChange={(name) => form.setData('name', name)}
                    error={errors.name}
                    required
                    max={150}
                />
                <SlugField slug={brand?.slug ?? null} />
                <TextField
                    id="brand-tagline"
                    label="Tagline"
                    value={form.data.tagline}
                    onChange={(tagline) => form.setData('tagline', tagline)}
                    error={errors.tagline}
                    max={160}
                />
                <TextField
                    id="brand-website"
                    type="url"
                    label="Website"
                    value={form.data.website_url}
                    onChange={(url) => form.setData('website_url', url)}
                    error={errors.website_url}
                    max={255}
                    hint="The whole address, starting with https://."
                />
            </DrawerSection>

            <DrawerSection title="Images">
                <ImageField
                    label="Logo"
                    current={brand?.logo ?? null}
                    file={form.data.logo}
                    onChange={(file) => form.setData('logo', file)}
                    error={errors.logo}
                />
                <ImageField
                    label="Cover"
                    current={brand?.cover ?? null}
                    file={form.data.cover}
                    onChange={(file) => form.setData('cover', file)}
                    removed={form.data.remove_cover}
                    onRemove={(removed) =>
                        form.setData('remove_cover', removed)
                    }
                    error={errors.cover}
                    hint="The wide picture at the top of its page."
                />
            </DrawerSection>

            <DrawerSection title="About">
                <TextAreaField
                    id="brand-description"
                    label="Description"
                    value={form.data.description}
                    onChange={(description) =>
                        form.setData('description', description)
                    }
                    error={errors.description}
                    max={5000}
                />
            </DrawerSection>

            <DrawerSection title="Facts">
                <RowsField
                    label="Facts"
                    rows={form.data.facts}
                    onChange={(facts) => form.setData('facts', facts)}
                    blank={() => ({ label: '', value: '' })}
                    addLabel="Add a fact"
                    max={12}
                    hint="Such as Founded: 1967."
                    render={(fact, change, index) => (
                        <>
                            <RowInput
                                label="Label"
                                value={fact.label}
                                max={40}
                                onChange={(label) => change({ ...fact, label })}
                                error={errors[`facts.${index}.label`]}
                                className="sm:max-w-[40%]"
                            />
                            <RowInput
                                label="Value"
                                value={fact.value}
                                max={160}
                                onChange={(value) => change({ ...fact, value })}
                                error={errors[`facts.${index}.value`]}
                            />
                        </>
                    )}
                />
            </DrawerSection>

            <DrawerSection title="What it makes">
                <RowsField
                    label="What it makes"
                    rows={form.data.makes}
                    onChange={(makes) => form.setData('makes', makes)}
                    blank={() => ''}
                    addLabel="Add one"
                    max={12}
                    hint="Such as Kitchens."
                    render={(make, change, index) => (
                        <RowInput
                            label="What it makes"
                            value={make}
                            max={60}
                            onChange={change}
                            error={errors[`makes.${index}`]}
                        />
                    )}
                />
            </DrawerSection>

            <DrawerSection title="Social media">
                <RowsField
                    label="Social links"
                    rows={form.data.socials}
                    onChange={(socials) => form.setData('socials', socials)}
                    blank={() => ({
                        platform:
                            platforms.find(
                                (one) =>
                                    !form.data.socials.some(
                                        (social) =>
                                            social.platform === one.value,
                                    ),
                            )?.value ?? '',
                        url: '',
                    })}
                    addLabel="Add a link"
                    max={platforms.length}
                    render={(social, change, index) => (
                        <>
                            <span className="flex min-w-0 flex-col gap-1 sm:w-40">
                                <Select
                                    aria-label="Platform"
                                    value={social.platform}
                                    onChange={(event) =>
                                        change({
                                            ...social,
                                            platform: event.target.value,
                                        })
                                    }
                                >
                                    {platforms.map((platform) => (
                                        <option
                                            key={platform.value}
                                            value={platform.value}
                                        >
                                            {platform.label}
                                        </option>
                                    ))}
                                </Select>
                                <FieldError
                                    message={
                                        errors[`socials.${index}.platform`]
                                    }
                                />
                            </span>
                            <RowInput
                                label="Link"
                                type="url"
                                value={social.url}
                                max={255}
                                onChange={(url) => change({ ...social, url })}
                                error={errors[`socials.${index}.url`]}
                            />
                        </>
                    )}
                />
            </DrawerSection>

            <DrawerSection title="Display">
                <SwitchField
                    id="brand-active"
                    label="On the website"
                    checked={form.data.is_active}
                    onChange={(on) => form.setData('is_active', on)}
                    error={errors.is_active}
                />
                <TextField
                    id="brand-order"
                    type="number"
                    label="Display order"
                    value={form.data.sort_order}
                    onChange={(order) => form.setData('sort_order', order)}
                    error={errors.sort_order}
                    hint="Lower comes first. Left empty, a new one goes last."
                />
            </DrawerSection>
        </CatalogDrawer>
    );
}

Brands.layout = {
    breadcrumbs: catalogCrumbs('Brands', brandsPage().url),
};
