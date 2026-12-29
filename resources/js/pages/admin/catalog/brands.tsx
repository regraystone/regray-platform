import { Head, router, useForm } from '@inertiajs/react';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useListFilters } from '@/components/admin/ui';
import {
    CardCover,
    CardGrid,
    CatalogCard,
    OutLink,
} from '@/components/admin/catalog/card';
import { CatalogDrawer } from '@/components/admin/catalog/drawer';
import {
    firstError,
    ImageField,
    LinesField,
    TextAreaField,
    TextField,
    useDrawer,
    WebsiteButton,
} from '@/components/admin/catalog/fields';
import {
    ArchivedWindow,
    CAN_RESTORE,
    FilterSelect,
    ListToolbar,
    useAsk,
    useRestore,
    ViewFacts,
} from '@/components/admin/catalog/list-parts';
import { catalogCrumbs } from '@/components/admin/catalog/nav';
import { Badge, PageHead, StaffButton } from '@/components/staff/ui';
import { brands as brandsPage } from '@/routes/admin/catalog';
import {
    archive,
    store,
    switchMethod,
    update,
} from '@/routes/admin/catalog/brands';
import { show as publicPage } from '@/routes/brands';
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
    const { ask, dialog } = useAsk();
    const restoring = useRestore();
    const isArchive = filters.status === 'archived';
    const open = drawer.state;

    const turn = (brand: BrandCard, on: boolean, onSuccess?: () => void) =>
        router.patch(
            switchMethod(brand.id).url,
            { on },
            { preserveScroll: true, preserveState: true, onSuccess },
        );
    const askHide = (brand: BrandCard, onSuccess?: () => void) =>
        ask({
            title: `Hide ${brand.name} from the website?`,
            happens: [
                brand.products_count === 0
                    ? 'Its page leaves the website.'
                    : `Its page and its ${brand.products_count} ${brand.products_count === 1 ? 'product leave' : 'products leave'} the website.`,
                'Inquiries and quotations that use them stay as they are.',
                'You can show it again at any time.',
            ],
            confirm: 'Hide brand',
            onConfirm: () => turn(brand, false, onSuccess),
        });
    const askArchive = (brand: BrandCard) =>
        ask(
            brand.busy === null
                ? {
                      title: `Archive ${brand.name}?`,
                      description: `It leaves this page and the website. ${CAN_RESTORE}`,
                      confirm: 'Archive brand',
                      onConfirm: () =>
                          router.delete(archive(brand.id).url, {
                              preserveScroll: true,
                          }),
                  }
                : {
                      title: `${brand.name} is still in use`,
                      description: `${brand.busy}, so it cannot be archived.${brand.active ? ' Hide it from the website instead.' : ''}`,
                      confirm: brand.active ? 'Hide instead' : 'Close',
                      tone: 'solid',
                      onConfirm: () => brand.active && askHide(brand),
                  },
        );
    const askRestore = (brand: BrandCard) =>
        restoring.ask(
            brand,
            'brand',
            'It returns to this page, hidden. Show it when it is ready for the website.',
        );

    return (
        <>
            <Head title="Brands" />
            <PageHead
                title="Brands"
                keepAction
                action={
                    !isArchive && (
                        <StaffButton onClick={drawer.add}>
                            <Plus aria-hidden={true} className="size-4" />
                            Add brand
                        </StaffButton>
                    )
                }
            >
                Manage the brands shown across Regray.
            </PageHead>

            <div className="flex flex-col gap-4 max-lg:mt-5 lg:-mt-2">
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
                            { value: 'active', label: 'Visible' },
                            { value: 'inactive', label: 'Hidden' },
                            { value: 'archived', label: 'Archived' },
                        ]}
                        onChange={(status) => apply({ status })}
                    />
                </ListToolbar>

                <CardGrid
                    empty={
                        brands.length > 0
                            ? null
                            : isArchive && !filters.q
                              ? 'No archived brands.'
                              : filters.q || filters.status
                                ? 'No brand matches. Try another name.'
                                : 'No brands yet. Add the first one.'
                    }
                >
                    {brands.map((brand) => (
                        <CatalogCard
                            key={brand.id}
                            name={brand.name}
                            text={
                                brand.archived
                                    ? `Archived by ${brand.archived_by ?? 'someone'}`
                                    : brand.tagline || 'No tagline yet'
                            }
                            cover={<BrandCover brand={brand} />}
                            status={<BrandStatus brand={brand} />}
                            note={brand.archived ?? brand.products}
                            isArchived={brand.archived !== null}
                            onView={() => drawer.view(brand)}
                            onEdit={() => drawer.edit(brand)}
                            onArchive={() => askArchive(brand)}
                            onRestore={() => askRestore(brand)}
                        />
                    ))}
                </CardGrid>
            </div>

            {open?.mode === 'view' && open.item && !open.item.archived && (
                <CatalogDrawer
                    open
                    mode="view"
                    title={open.item.name}
                    description={open.item.tagline ?? undefined}
                    processing={false}
                    onClose={drawer.close}
                    onEdit={drawer.toEdit}
                    onSubmit={drawer.close}
                >
                    <BrandDetails brand={open.item} />
                </CatalogDrawer>
            )}
            <ArchivedWindow
                item={open?.item?.archived ? open.item : null}
                onClose={drawer.close}
                onRestore={() => {
                    drawer.close();

                    if (open?.item) {
                        askRestore(open.item);
                    }
                }}
            />
            {open && open.mode !== 'view' && (
                <BrandWindow
                    key={open.item?.id ?? 'new'}
                    brand={open.item}
                    platforms={platforms}
                    onClose={drawer.close}
                    onHide={askHide}
                    onShow={(brand, onSuccess) =>
                        ask({
                            title: `Show ${brand.name} on the website?`,
                            description:
                                'Clients can see its page and products right away.',
                            confirm: 'Show brand',
                            tone: 'solid',
                            onConfirm: () => turn(brand, true, onSuccess),
                        })
                    }
                />
            )}
            {dialog}
            {restoring.dialog}
        </>
    );
}

/** A brand's cover with its logo over it. The logos are white, so the ground is dark. */
function BrandCover({ brand }: { brand: BrandCard }) {
    return (
        <CardCover image={brand.cover}>
            <div aria-hidden={true} className="absolute inset-0 bg-black/30" />
            <img
                src={brand.logo}
                alt=""
                loading="lazy"
                className="relative max-h-[30%] max-w-[45%] object-contain"
            />
        </CardCover>
    );
}

function BrandStatus({ brand }: { brand: BrandCard }) {
    return brand.archived ? (
        <Badge label="Archived" tone="slate" />
    ) : (
        <Badge
            label={brand.active ? 'Visible' : 'Hidden'}
            tone={brand.active ? 'green' : 'slate'}
        />
    );
}

/** Everything about a brand, to read. */
function BrandDetails({ brand }: { brand: BrandCard }) {
    const { values } = brand;

    return (
        <>
            <div className="flex flex-col items-start gap-5">
                <div className="w-full overflow-hidden rounded-md">
                    <BrandCover brand={brand} />
                </div>
                <BrandStatus brand={brand} />
                <p className="text-sm leading-relaxed whitespace-pre-line">
                    {values.description || 'No description yet'}
                </p>
            </div>
            <ViewFacts
                items={[
                    ...values.facts.map((fact): [string, string] => [
                        fact.label,
                        fact.value,
                    ]),
                    ['What it makes', values.makes.join(', ') || 'None yet'],
                    [
                        'Public page',
                        brand.active ? (
                            <OutLink
                                key="page"
                                href={publicPage(brand.slug).url}
                            >
                                /brands/{brand.slug}
                            </OutLink>
                        ) : (
                            'Hidden, so it has no page'
                        ),
                    ],
                    ['Display order', values.sort_order],
                    ['In the catalog', brand.products],
                ]}
            />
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
    sort_order: '',
};

type Form = BrandValues & {
    logo: File | null;
    cover: File | null;
    remove_cover: boolean;
};

/** "Founded: 1967" as a fact. Without its label the server asks for it. */
function toFact(line: string): BrandValues['facts'][number] {
    const at = line.indexOf(':');

    return at < 0
        ? { label: '', value: line }
        : { label: line.slice(0, at).trim(), value: line.slice(at + 1).trim() };
}

/** Which platform a link is of, read from its address. Empty when it is none of them. */
function platformOf(url: string, platforms: Option[]): string {
    const host = (/^(?:https?:\/\/)?([^/?#]+)/i.exec(url)?.[1] ?? '')
        .toLowerCase()
        .replace('youtu.be', 'youtube')
        .replace(/^(www\.)?fb\./, 'facebook.');

    return (
        platforms.find((one) => host.split('.').includes(one.value))?.value ??
        ''
    );
}

/** The window that adds or changes a brand. */
function BrandWindow({
    brand,
    platforms,
    onClose,
    onHide,
    onShow,
}: {
    brand: BrandCard | null;
    platforms: Option[];
    onClose: () => void;
    onHide: (brand: BrandCard, onSuccess: () => void) => void;
    onShow: (brand: BrandCard, onSuccess: () => void) => void;
}) {
    const [isVisible, setIsVisible] = useState(brand?.active ?? true);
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
            wide
            mode={brand === null ? 'add' : 'edit'}
            title={brand === null ? 'Add brand' : `Edit ${brand.name}`}
            confirm={brand === null ? 'Add brand' : 'Save brand'}
            processing={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.submit(brand === null ? store() : update(brand.id), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(onClose),
                })
            }
        >
            <div className="grid gap-x-6 gap-y-5 sm:grid-cols-2">
                <div className="flex min-w-0 flex-col gap-5">
                    <TextField
                        id="brand-name"
                        label="Name"
                        value={form.data.name}
                        onChange={(name) => form.setData('name', name)}
                        error={errors.name}
                        required
                        max={150}
                    />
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
                    <TextField
                        id="brand-order"
                        type="number"
                        label="Display order"
                        value={form.data.sort_order}
                        onChange={(order) => form.setData('sort_order', order)}
                        error={errors.sort_order}
                        hint="Lower comes first."
                    />
                </div>
                <div className="flex min-w-0 flex-col gap-5">
                    <ImageField
                        label="Logo"
                        current={brand?.logo ?? null}
                        file={form.data.logo}
                        onChange={(file) => form.setData('logo', file)}
                        error={errors.logo}
                        dark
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
                </div>
            </div>
            <div className="grid gap-4 sm:grid-cols-3">
                <LinesField
                    id="brand-facts"
                    label="Facts, one on each line"
                    lines={brand?.values.facts.map(
                        (fact) => `${fact.label}: ${fact.value}`,
                    )}
                    onChange={(lines) =>
                        form.setData('facts', lines.map(toFact))
                    }
                    error={firstError(errors, 'facts')}
                    hint="Such as Founded: 1967"
                />
                <LinesField
                    id="brand-makes"
                    label="What it makes, one on each line"
                    lines={brand?.values.makes}
                    onChange={(makes) => form.setData('makes', makes)}
                    error={firstError(errors, 'makes')}
                />
                <LinesField
                    id="brand-socials"
                    label="Social links, one on each line"
                    lines={brand?.values.socials.map((social) => social.url)}
                    onChange={(lines) =>
                        form.setData(
                            'socials',
                            lines.map(
                                (url) =>
                                    // A saved link keeps its platform, whatever its address says.
                                    brand?.values.socials.find(
                                        (social) => social.url === url,
                                    ) ?? {
                                        platform: platformOf(url, platforms),
                                        url,
                                    },
                            ),
                        )
                    }
                    error={firstError(errors, 'socials')}
                />
            </div>
            {brand && (
                <WebsiteButton
                    label={
                        isVisible
                            ? 'Hide from the website'
                            : 'Show on the website'
                    }
                    text={
                        isVisible
                            ? 'Its page and products leave the website until you show it again.'
                            : 'Its page and products are off the website now.'
                    }
                    onClick={() =>
                        isVisible
                            ? onHide(brand, () => setIsVisible(false))
                            : onShow(brand, () => setIsVisible(true))
                    }
                />
            )}
        </CatalogDrawer>
    );
}

Brands.layout = {
    breadcrumbs: catalogCrumbs('Brands', brandsPage().url),
};
