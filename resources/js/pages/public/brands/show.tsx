import { Head, InfiniteScroll, Link, router } from '@inertiajs/react';
import { Globe, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { BrandLogo } from '@/components/public/brand-logo';
import { ProductCard } from '@/components/public/product-card';
import { socialIcon } from '@/components/public/social-links';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import brands from '@/routes/brands';
import type {
    BrandCard,
    ProductCard as Product,
    ProjectCard as Project,
} from '@/types/public';

type BrandDetails = BrandCard & {
    website_url: string | null;
    has_company_profile: boolean;
    socials: { platform: string; label: string; url: string }[];
    facts: { label: string; value: string }[];
};

const ALL = 'all';

const GRID = 'grid grid-cols-2 gap-3.5 md:grid-cols-3 md:gap-4 lg:gap-5';

type Collection = 'all' | 'stones' | 'furniture';

/** The collection's filters, as the address has them. */
type Filters = {
    collection: Collection;
    category: string | null;
    search: string | null;
};

/** The first filter, as Regray's brand page has it. */
const COLLECTIONS: { value: Collection; label: string }[] = [
    { value: 'all', label: 'All Categories' },
    { value: 'stones', label: 'Natural Stones' },
    { value: 'furniture', label: 'Furnitures' },
];

const WORDS: Record<Collection, { search: string; more: string }> = {
    all: { search: 'Search products', more: 'Show more products' },
    stones: { search: 'Search stones', more: 'Show more stones' },
    furniture: { search: 'Search furnitures', more: 'Show more furnitures' },
};

const heroButton =
    'flex h-12.5 items-center justify-center gap-2.5 border border-white text-[0.8125rem] font-semibold tracking-[0.08em] text-white uppercase transition-colors hover:bg-white hover:text-foreground';

export default function BrandShow({
    brand,
    products,
    hasProducts,
    filters,
    stoneTypes,
    furnitureTypes,
    projects,
    otherBrands,
}: {
    brand: BrandDetails;
    products: { data: Product[] };
    hasProducts: boolean;
    filters: Filters;
    stoneTypes: string[];
    furnitureTypes: string[];
    projects: Project[];
    otherBrands: BrandCard[];
}) {
    const sections = [
        { id: 'overview', label: 'Overview' },
        ...(hasProducts ? [{ id: 'collection', label: 'Collection' }] : []),
        ...(projects.length ? [{ id: 'projects', label: 'Projects' }] : []),
    ];
    const current = useCurrentSection(sections.map((section) => section.id));

    return (
        <>
            <Head title={brand.name}>
                {brand.tagline && (
                    <meta name="description" content={brand.tagline} />
                )}
            </Head>
            <div className="px-4 py-6 sm:px-8 lg:py-8">
                <div className="w-full font-light">
                    <section aria-label={brand.name}>
                        <div className="relative h-[72svh] min-h-105 overflow-hidden bg-night text-white sm:h-[calc(100svh-10.5rem)]">
                            {brand.cover && (
                                <img
                                    alt=""
                                    fetchPriority="high"
                                    className="absolute inset-0 size-full object-cover"
                                    src={brand.cover}
                                />
                            )}
                            <div
                                aria-hidden
                                className="absolute inset-0 bg-[linear-gradient(180deg,rgb(0_0_0/0.25)_0%,rgb(0_0_0/0)_30%,rgb(0_0_0/0)_45%,rgb(0_0_0/0.6)_100%)]"
                            />
                            <nav
                                aria-label="Breadcrumb"
                                className="absolute top-[clamp(1.25rem,2.5vw,2.25rem)] left-[clamp(1.25rem,3vw,3rem)] text-xs tracking-[0.08em] uppercase"
                            >
                                <ol className="flex flex-wrap gap-2">
                                    <li>
                                        <Link
                                            href={brands.index()}
                                            className="hover:underline"
                                        >
                                            ← Our brands
                                        </Link>
                                    </li>
                                    <li aria-hidden>/</li>
                                    <li aria-current="page">{brand.name}</li>
                                </ol>
                            </nav>
                            <div className="absolute inset-x-[clamp(1.25rem,3vw,3rem)] bottom-[clamp(1.75rem,4vw,3.5rem)] flex flex-wrap items-end justify-between gap-6">
                                <div className="flex max-w-180 flex-col gap-4.5">
                                    <h1 className="leading-none [--logo:1.1] sm:[--logo:1.5]">
                                        <BrandLogo
                                            slug={brand.slug}
                                            name={brand.name}
                                            src={brand.logo}
                                            className="max-h-28 max-w-[80vw] object-left"
                                        />
                                    </h1>
                                    {brand.tagline && (
                                        <p className="font-display text-[clamp(1.125rem,1.6vw,1.5rem)] leading-[1.35] font-light text-balance">
                                            {brand.tagline}
                                        </p>
                                    )}
                                </div>
                                <div className="flex flex-wrap items-center gap-2.5">
                                    {brand.website_url && (
                                        <a
                                            href={brand.website_url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            aria-label={`${brand.name}'s website (opens in a new tab)`}
                                            className={`${heroButton} px-5`}
                                        >
                                            <Globe
                                                className="size-4"
                                                aria-hidden
                                            />
                                            Website
                                        </a>
                                    )}
                                    {brand.socials.map((social) => (
                                        <a
                                            key={social.platform}
                                            href={social.url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            aria-label={`${brand.name} on ${social.label} (opens in a new tab)`}
                                            title={`${brand.name} on ${social.label}`}
                                            className={`${heroButton} w-12.5`}
                                        >
                                            {socialIcon(social.platform)}
                                        </a>
                                    ))}
                                </div>
                            </div>
                        </div>
                    </section>

                    <nav
                        aria-label="On this page"
                        className="sticky top-20 z-20 -mx-4 border-y border-border bg-background/95 px-4 backdrop-blur-md sm:-mx-8 sm:px-8"
                    >
                        <div className="flex items-center justify-between gap-6">
                            <span className="hidden flex-none font-display text-sm font-normal tracking-[0.1em] uppercase lg:block">
                                {brand.name}
                            </span>
                            <ul className="flex [scrollbar-width:none] items-stretch gap-[clamp(1.125rem,2.6vw,2.25rem)] overflow-x-auto text-xs tracking-[0.1em] uppercase">
                                {sections.map((section) => (
                                    <li key={section.id} className="flex">
                                        <a
                                            href={`#${section.id}`}
                                            aria-current={
                                                current === section.id
                                                    ? 'location'
                                                    : undefined
                                            }
                                            className="flex h-14 items-center whitespace-nowrap text-muted-foreground transition-[color,box-shadow] hover:text-foreground aria-[current]:text-foreground aria-[current]:shadow-[inset_0_-2px_0_currentColor]"
                                        >
                                            {section.label}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </nav>

                    <section
                        id="overview"
                        className="grid scroll-mt-40 gap-[clamp(2.5rem,6vw,7.5rem)] py-[clamp(4rem,8vw,7.5rem)] lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]"
                    >
                        <div className="flex max-w-190 flex-col gap-6">
                            <p className="text-[0.8125rem] tracking-[0.14em] text-muted-foreground uppercase">
                                About {brand.name}
                            </p>
                            <p className="font-display text-[clamp(1.5rem,2.3vw,2.25rem)] leading-[1.3] font-light text-pretty">
                                {brand.description}
                            </p>
                            {brand.has_company_profile && (
                                <Link
                                    href={brands.companyProfile()}
                                    className="mt-2 inline-flex min-h-12.5 items-center gap-3 self-start border border-foreground px-6 text-[0.8125rem] font-semibold tracking-[0.08em] uppercase transition-colors hover:bg-foreground hover:text-background"
                                >
                                    Company profile
                                </Link>
                            )}
                        </div>
                        <dl className="self-start border-t border-foreground">
                            {brand.facts.map((fact) => (
                                <div
                                    key={fact.label}
                                    className="grid grid-cols-[8.75rem_1fr] gap-4 border-b border-border py-4"
                                >
                                    <dt className="pt-0.5 text-xs tracking-[0.1em] text-muted-foreground uppercase">
                                        {fact.label}
                                    </dt>
                                    <dd className="text-base leading-normal">
                                        {fact.value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </section>

                    {hasProducts && (
                        <Collection
                            products={products}
                            filters={filters}
                            stoneTypes={stoneTypes}
                            furnitureTypes={furnitureTypes}
                        />
                    )}

                    {projects.length > 0 && (
                        <section
                            id="projects"
                            aria-labelledby="brand-projects-heading"
                            className="scroll-mt-40 pt-[clamp(2.5rem,5vw,4.5rem)]"
                        >
                            <div className="mb-6 border-b border-sidebar-border pb-4">
                                <h2
                                    id="brand-projects-heading"
                                    className="font-display text-[clamp(1.5rem,2vw,2rem)] font-light tracking-[0.06em] uppercase"
                                >
                                    Our Projects
                                </h2>
                                <p className="mt-2 max-w-2xl text-base leading-relaxed font-normal text-secondary-foreground">
                                    Restaurants, offices, clinics and homes
                                    across the Philippines, finished in the
                                    stone we supply and install.
                                </p>
                            </div>
                            <ul className="grid grid-cols-2 gap-x-3.5 gap-y-7 sm:gap-x-6 sm:gap-y-8 lg:grid-cols-3">
                                {projects.map((project) => (
                                    <li key={project.slug}>
                                        <Link
                                            href={project.url}
                                            className="group flex flex-col gap-3 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                        >
                                            <div className="aspect-4/3 overflow-hidden bg-muted">
                                                <img
                                                    alt=""
                                                    loading="lazy"
                                                    className="size-full object-cover transition-transform duration-500 group-hover:scale-105"
                                                    src={project.cover}
                                                />
                                            </div>
                                            <span className="flex flex-col gap-1">
                                                <span className="text-base font-semibold uppercase">
                                                    {project.name}
                                                </span>
                                                <span className="text-sm font-normal text-secondary-foreground">
                                                    {project.location} ·{' '}
                                                    {project.year}
                                                </span>
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    <section
                        aria-labelledby="brand-others"
                        className="-mx-4 mt-[clamp(4.5rem,8vw,7.5rem)] -mb-6 flex flex-col items-center gap-10 bg-navy px-4 py-[clamp(4.5rem,8vw,7.5rem)] text-white sm:-mx-8 sm:-mb-8 sm:px-8"
                    >
                        <h2
                            id="brand-others"
                            className="text-[0.8125rem] font-semibold tracking-[0.14em] uppercase"
                        >
                            More from Regray Design Group
                        </h2>
                        <ul className="flex w-full max-w-275 flex-wrap items-center justify-center gap-x-8 gap-y-10 [--logo:0.6] sm:[--logo:0.8]">
                            {otherBrands.map((other) => (
                                <li
                                    key={other.slug}
                                    className="flex basis-[calc((100%-2rem)/2)] justify-center sm:basis-[calc((100%-4rem)/3)] lg:basis-[calc((100%-8rem)/5)]"
                                >
                                    <Link
                                        href={other.url}
                                        title={other.name}
                                        className="flex min-h-18 w-full items-center justify-center opacity-85 transition-opacity duration-300 hover:opacity-100"
                                    >
                                        <BrandLogo
                                            slug={other.slug}
                                            name={other.name}
                                            src={other.logo}
                                        />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                </div>
            </div>
        </>
    );
}

/**
 * The brand's stones and furniture, filtered as on Regray's brand page: a
 * category, then, for stones or furniture, its type. Each change asks the
 * server for the first page again, and "Show more" fetches the next one.
 */
function Collection({
    products,
    filters,
    stoneTypes,
    furnitureTypes,
}: {
    products: { data: Product[] };
    filters: Filters;
    stoneTypes: string[];
    furnitureTypes: string[];
}) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [collection, setCollection] = useState<Collection>(
        filters.collection,
    );
    const [category, setCategory] = useState(filters.category ?? ALL);
    const [loading, setLoading] = useState(false);
    const typing = useRef<number | null>(null);
    const types =
        collection === 'stones'
            ? stoneTypes
            : collection === 'furniture'
              ? furnitureTypes
              : null;

    const load = (next: {
        search: string;
        collection: Collection;
        category: string;
    }) => {
        if (typing.current !== null) {
            window.clearTimeout(typing.current);
            typing.current = null;
        }

        router.get(
            window.location.pathname,
            {
                ...(next.collection !== 'all' && {
                    collection: next.collection,
                }),
                ...(next.collection !== 'all' &&
                    next.category !== ALL && { category: next.category }),
                ...(next.search.trim() !== '' && {
                    search: next.search.trim(),
                }),
            },
            {
                only: ['products', 'filters'],
                reset: ['products'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
    };

    useEffect(
        () => () => {
            if (typing.current !== null) {
                window.clearTimeout(typing.current);
            }
        },
        [],
    );

    return (
        <div id="collection" className="scroll-mt-40">
            <section
                aria-labelledby="brand-collection-heading"
                className="pb-12"
            >
                <div className="mb-6 border-b border-sidebar-border pb-4">
                    <h2
                        id="brand-collection-heading"
                        className="font-display text-[clamp(1.5rem,2vw,2rem)] font-light tracking-[0.06em] uppercase"
                    >
                        Our Collection
                    </h2>
                </div>
                <div className="mb-6 flex flex-col gap-4 border-b border-sidebar-border pb-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="relative w-full sm:max-w-xs">
                        <Search
                            className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-secondary-foreground"
                            aria-hidden
                        />
                        <input
                            type="search"
                            value={search}
                            onChange={(event) => {
                                const value = event.target.value;
                                setSearch(value);

                                if (typing.current !== null) {
                                    window.clearTimeout(typing.current);
                                }

                                // Asks once they pause typing, not on every letter.
                                typing.current = window.setTimeout(
                                    () =>
                                        load({
                                            search: value,
                                            collection,
                                            category,
                                        }),
                                    300,
                                );
                            }}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter') {
                                    load({ search, collection, category });
                                }
                            }}
                            placeholder={WORDS[collection].search}
                            aria-label={WORDS[collection].search}
                            className="flex h-11 w-full min-w-0 rounded-none border border-input bg-transparent py-2 pr-9 pl-9 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 [&::-webkit-search-cancel-button]:appearance-none"
                        />
                    </div>
                    <div className="flex w-full flex-col gap-4 sm:w-auto sm:flex-row">
                        <div className="w-full sm:w-44">
                            <Select
                                value={collection}
                                onValueChange={(value) => {
                                    // A new category starts its types over.
                                    setCollection(value as Collection);
                                    setCategory(ALL);
                                    load({
                                        search,
                                        collection: value as Collection,
                                        category: ALL,
                                    });
                                }}
                            >
                                <SelectTrigger
                                    className="w-full rounded-none"
                                    aria-label="Category"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent className="rounded-none">
                                    {COLLECTIONS.map((option) => (
                                        <SelectItem
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        {types && (
                            <div className="w-full sm:w-52">
                                <Select
                                    value={category}
                                    onValueChange={(value) => {
                                        setCategory(value);
                                        load({
                                            search,
                                            collection,
                                            category: value,
                                        });
                                    }}
                                >
                                    <SelectTrigger
                                        className="w-full rounded-none"
                                        aria-label={
                                            collection === 'stones'
                                                ? 'Stone type'
                                                : 'Product type'
                                        }
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent className="rounded-none">
                                        <SelectItem value={ALL}>
                                            All Product Type
                                        </SelectItem>
                                        {types.map((name) => (
                                            <SelectItem key={name} value={name}>
                                                {name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        )}
                    </div>
                </div>
                <div aria-live="polite" aria-busy={loading}>
                    <div className="sr-only" aria-live="polite" aria-atomic>
                        {loading
                            ? 'Loading products'
                            : `${products.data.length} ${products.data.length === 1 ? 'product' : 'products'} found`}
                    </div>
                    {loading ? (
                        <CardSkeletons count={6} />
                    ) : products.data.length === 0 ? (
                        <div className="flex flex-col items-center gap-3 py-16 text-center">
                            <p className="text-lg">No products match.</p>
                            <button
                                type="button"
                                onClick={() => {
                                    setSearch('');
                                    setCollection('all');
                                    setCategory(ALL);
                                    load({
                                        search: '',
                                        collection: 'all',
                                        category: ALL,
                                    });
                                }}
                                className="cursor-pointer border-b border-foreground pb-1 text-sm tracking-[0.04em] uppercase transition-opacity hover:opacity-70"
                            >
                                Clear the search
                            </button>
                        </div>
                    ) : (
                        <InfiniteScroll
                            data="products"
                            // Each next page on a button, so the sections under the collection stay in reach.
                            manual
                            next={({ loading: fetching, hasMore, fetch }) =>
                                fetching ? (
                                    <CardSkeletons count={3} className="mt-4" />
                                ) : hasMore ? (
                                    <div className="mt-12 flex justify-center">
                                        <button
                                            type="button"
                                            onClick={fetch}
                                            className="cursor-pointer border-b border-foreground px-3 pb-3.5 text-[0.8125rem] tracking-[0.04em] uppercase transition-opacity hover:opacity-70"
                                        >
                                            {WORDS[collection].more}
                                        </button>
                                    </div>
                                ) : null
                            }
                        >
                            <div className={GRID}>
                                {products.data.map((product) => (
                                    <ProductCard
                                        key={product.slug}
                                        product={product}
                                    />
                                ))}
                            </div>
                        </InfiniteScroll>
                    )}
                </div>
            </section>
        </div>
    );
}

/** Product cards drawn as grey blocks while the list loads. */
function CardSkeletons({
    count,
    className,
}: {
    count: number;
    className?: string;
}) {
    return (
        <div aria-hidden className={`${GRID} ${className ?? ''}`}>
            {Array.from({ length: count }, (_, index) => (
                <div
                    key={index}
                    className={
                        index >= 2 && count === 3
                            ? 'hidden md:block'
                            : undefined
                    }
                >
                    <Skeleton className="aspect-square w-full rounded-none" />
                    <div className="space-y-2 pt-3">
                        <Skeleton className="h-5 w-2/3 rounded-none" />
                        <Skeleton className="h-4 w-1/2 rounded-none" />
                    </div>
                </div>
            ))}
        </div>
    );
}

/** The section of the page being read, for the "On this page" links. */
function useCurrentSection(ids: string[]): string | null {
    const [current, setCurrent] = useState<string | null>(null);
    const key = ids.join(',');

    useEffect(() => {
        const sections = key
            .split(',')
            .map((id) => document.getElementById(id))
            .filter((element): element is HTMLElement => element !== null);

        const update = () => {
            // The last section whose top has passed the sticky bars.
            let found: string | null = null;

            for (const section of sections) {
                if (section.getBoundingClientRect().top <= 180) {
                    found = section.id;
                }
            }

            setCurrent(found);
        };

        update();
        window.addEventListener('scroll', update, { passive: true });

        return () => window.removeEventListener('scroll', update);
    }, [key]);

    return current;
}
