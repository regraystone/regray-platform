import { Head, Link, usePage } from '@inertiajs/react';
import { Globe, Search } from 'lucide-react';
import { useDeferredValue, useEffect, useMemo, useState } from 'react';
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

const PAGE_SIZE = 24;
const ALL = 'all';

const heroButton =
    'flex h-12.5 items-center justify-center gap-2.5 border border-white text-[0.8125rem] font-semibold tracking-[0.08em] text-white uppercase transition-colors hover:bg-white hover:text-foreground';

export default function BrandShow({
    brand,
    products,
    categories,
    projects,
    otherBrands,
}: {
    brand: BrandDetails;
    products: Product[];
    categories: string[];
    projects: Project[];
    otherBrands: BrandCard[];
}) {
    const sections = [
        { id: 'overview', label: 'Overview' },
        ...(products.length ? [{ id: 'collection', label: 'Collection' }] : []),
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

                    {products.length > 0 && (
                        <Collection
                            products={products}
                            categories={categories}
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

/** The brand's stones and furniture, searchable and filtered by type. */
function Collection({
    products,
    categories,
}: {
    products: Product[];
    categories: string[];
}) {
    // A stone page's "Marble" link opens the collection on that category.
    const { url } = usePage();
    const asked = new URLSearchParams(
        url.split('?')[1]?.split('#')[0] ?? '',
    ).get('category');
    const [search, setSearch] = useState('');
    const [category, setCategory] = useState(
        asked && categories.includes(asked) ? asked : ALL,
    );
    const [shown, setShown] = useState(PAGE_SIZE);
    const query = useDeferredValue(search.trim().toLowerCase());

    const matches = useMemo(
        () =>
            products.filter(
                (product) =>
                    (category === ALL || product.category === category) &&
                    (query === '' ||
                        product.name.toLowerCase().includes(query) ||
                        (product.category ?? '').toLowerCase().includes(query)),
            ),
        [products, category, query],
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
                                setSearch(event.target.value);
                                setShown(PAGE_SIZE);
                            }}
                            placeholder="Search products"
                            aria-label="Search products"
                            className="flex h-11 w-full min-w-0 rounded-none border border-input bg-transparent py-2 pr-9 pl-9 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 [&::-webkit-search-cancel-button]:appearance-none"
                        />
                    </div>
                    {categories.length > 1 && (
                        <div className="w-full sm:w-44">
                            <Select
                                value={category}
                                onValueChange={(value) => {
                                    setCategory(value);
                                    setShown(PAGE_SIZE);
                                }}
                            >
                                <SelectTrigger
                                    className="w-full rounded-none"
                                    aria-label="Category"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent className="rounded-none">
                                    <SelectItem value={ALL}>
                                        All Categories
                                    </SelectItem>
                                    {categories.map((name) => (
                                        <SelectItem key={name} value={name}>
                                            {name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    )}
                </div>
                <div aria-live="polite">
                    <div className="sr-only" aria-live="polite" aria-atomic>
                        {matches.length}{' '}
                        {matches.length === 1 ? 'product' : 'products'} found
                    </div>
                    {matches.length === 0 ? (
                        <div className="flex flex-col items-center gap-3 py-16 text-center">
                            <p className="text-lg">No products match.</p>
                            <button
                                type="button"
                                onClick={() => {
                                    setSearch('');
                                    setCategory(ALL);
                                }}
                                className="cursor-pointer border-b border-foreground pb-1 text-sm tracking-[0.04em] uppercase transition-opacity hover:opacity-70"
                            >
                                Clear the search
                            </button>
                        </div>
                    ) : (
                        <div className="grid grid-cols-2 gap-3.5 md:grid-cols-3 md:gap-4 lg:gap-5">
                            {matches.slice(0, shown).map((product) => (
                                <ProductCard
                                    key={product.slug}
                                    product={product}
                                />
                            ))}
                        </div>
                    )}
                    {matches.length > shown && (
                        <div className="mt-12 flex justify-center">
                            <button
                                type="button"
                                onClick={() =>
                                    setShown((count) => count + PAGE_SIZE)
                                }
                                className="cursor-pointer border-b border-foreground px-3 pb-3.5 text-[0.8125rem] tracking-[0.04em] uppercase transition-opacity hover:opacity-70"
                            >
                                Show more products
                            </button>
                        </div>
                    )}
                </div>
            </section>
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
