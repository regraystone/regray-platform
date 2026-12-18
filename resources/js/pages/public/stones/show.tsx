import { Head, Link } from '@inertiajs/react';
import { ProductBreadcrumb } from '@/components/public/breadcrumb';
import { ProductGallery } from '@/components/public/product-gallery';
import { QuoteActions, QuoteBar } from '@/components/public/quote-actions';
import { RelatedProducts } from '@/components/public/related-products';
import { categoryUrl } from '@/lib/catalog-links';
import { showroom } from '@/routes';
import type { ProductCard, ProjectCard } from '@/types/public';

type Stone = {
    slug: string;
    name: string;
    description: string | null;
    brand: { name: string; url: string } | null;
    type: string;
    origin: string | null;
    size_note: string | null;
    images: string[];
    slabs: { size: string | null; thickness: string | null }[];
    finishes: string[];
    edge_profiles: string[];
    applications: string[];
    care_tips: string[];
};

const smallHeading =
    'mb-3 font-sans text-xs font-semibold tracking-[0.12em] uppercase';

export default function StoneShow({
    stone,
    projects,
    more,
}: {
    stone: Stone;
    projects: ProjectCard[];
    more: ProductCard[];
}) {
    const kind = stone.type.toLowerCase();

    return (
        <>
            <Head title={stone.name}>
                {stone.description && (
                    <meta name="description" content={stone.description} />
                )}
            </Head>
            <div className="px-4 py-6 sm:px-8 lg:py-8">
                <div className="w-full pb-24 lg:pb-0">
                    <ProductBreadcrumb
                        trail={
                            stone.brand
                                ? [
                                      {
                                          label: stone.brand.name,
                                          url: stone.brand.url,
                                      },
                                      {
                                          label: stone.type,
                                          url: categoryUrl(
                                              stone.brand.url,
                                              stone.type,
                                          ),
                                      },
                                  ]
                                : []
                        }
                        current={stone.name}
                    />
                    <section
                        aria-label={stone.name}
                        className="grid grid-cols-1 items-start gap-[clamp(1.5rem,4vw,4.5rem)] pb-[clamp(3.5rem,7vw,6rem)] md:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)] lg:grid-cols-[minmax(0,1fr)_minmax(22rem,1.2fr)]"
                    >
                        <ProductGallery
                            name={stone.name}
                            alt={`${stone.name}, ${kind}`}
                            images={stone.images}
                        />
                        <div className="flex flex-col gap-7">
                            <div className="flex flex-col gap-3">
                                <p className="text-xs tracking-[0.14em] text-secondary-foreground uppercase">
                                    {[stone.type, stone.brand?.name]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                                <h1 className="text-[clamp(2rem,3vw,2.875rem)] leading-[1.05] font-light tracking-[0.02em] uppercase">
                                    {stone.name}
                                </h1>
                                {stone.description && (
                                    <p className="text-base leading-relaxed text-pretty text-secondary-foreground">
                                        {stone.description}
                                    </p>
                                )}
                            </div>
                            <dl className="grid grid-cols-2 border-t border-border pt-5 text-[0.9375rem]">
                                <div>
                                    <dt className="text-xs tracking-[0.12em] text-secondary-foreground uppercase">
                                        Stone type
                                    </dt>
                                    <dd className="mt-1">{stone.type}</dd>
                                </div>
                                {stone.origin && (
                                    <div>
                                        <dt className="text-xs tracking-[0.12em] text-secondary-foreground uppercase">
                                            Origin
                                        </dt>
                                        <dd className="mt-1">{stone.origin}</dd>
                                    </div>
                                )}
                            </dl>
                            {stone.slabs.length > 0 && (
                                <div className="border-t border-border pt-5">
                                    <h3 className={smallHeading}>
                                        Available slabs
                                    </h3>
                                    <table className="w-full table-fixed border-collapse text-left text-[0.9375rem]">
                                        <thead>
                                            <tr className="border-b border-border">
                                                <th
                                                    scope="col"
                                                    className="w-1/2 py-2 pr-4 text-xs font-normal tracking-[0.08em] text-secondary-foreground uppercase"
                                                >
                                                    Size
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="py-2 text-xs font-normal tracking-[0.08em] text-secondary-foreground uppercase"
                                                >
                                                    Thickness
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {stone.slabs.map((slab, index) => (
                                                <tr
                                                    key={index}
                                                    className="border-b border-border last:border-0"
                                                >
                                                    <td className="py-2.5 pr-4 align-top break-words">
                                                        {slab.size ?? '—'}
                                                    </td>
                                                    <td className="py-2.5 align-top break-words">
                                                        {slab.thickness ?? '—'}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                    {stone.size_note && (
                                        <p className="mt-3 text-[0.8125rem] leading-relaxed text-secondary-foreground">
                                            {stone.size_note}
                                        </p>
                                    )}
                                </div>
                            )}
                            <Chips title="Finishes" items={stone.finishes} />
                            <Chips
                                title="Edge profiles"
                                items={stone.edge_profiles}
                            />
                            <div className="flex flex-col gap-3 border-t border-border pt-5">
                                <QuoteActions />
                                <p className="text-[0.8125rem] leading-relaxed text-secondary-foreground">
                                    Prefer to see the slabs in person?{' '}
                                    <Link
                                        href={showroom()}
                                        className="border-b border-current text-foreground"
                                    >
                                        Book a showroom visit
                                    </Link>
                                </p>
                            </div>
                        </div>
                    </section>

                    {(stone.applications.length > 0 ||
                        stone.care_tips.length > 0) && (
                        <section
                            aria-label="Uses and care"
                            className="grid grid-cols-1 gap-x-16 gap-y-10 border-t border-border pt-10 pb-[clamp(3rem,6vw,5rem)] md:grid-cols-2"
                        >
                            <Bullets
                                title="Applications"
                                items={stone.applications}
                            />
                            <Bullets
                                title="Care & maintenance"
                                items={stone.care_tips}
                            />
                        </section>
                    )}

                    {projects.length > 0 && (
                        <section
                            aria-labelledby="stone-showcases"
                            className="border-t border-border pt-10 pb-[clamp(3rem,6vw,5rem)]"
                        >
                            <h2
                                id="stone-showcases"
                                className="mb-7 text-[clamp(1.375rem,1.8vw,1.75rem)] font-light tracking-[0.02em] uppercase"
                            >
                                Used in
                            </h2>
                            <ul className="grid grid-cols-1 gap-x-5 gap-y-8 sm:grid-cols-2 lg:grid-cols-3">
                                {projects.map((project) => (
                                    <li key={project.slug}>
                                        <Link
                                            href={project.url}
                                            className="group flex flex-col gap-3"
                                        >
                                            <div className="aspect-4/3 overflow-hidden bg-muted">
                                                <img
                                                    alt=""
                                                    loading="lazy"
                                                    className="size-full object-cover transition-transform duration-500 group-hover:scale-[1.03] motion-reduce:transition-none"
                                                    src={project.cover}
                                                />
                                            </div>
                                            <span className="flex flex-col gap-0.5">
                                                <span className="text-[0.9375rem]">
                                                    {project.name}
                                                </span>
                                                <span className="text-xs text-secondary-foreground">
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

                    <RelatedProducts
                        id="stone-related"
                        title={`More ${kind}`}
                        allUrl={
                            stone.brand
                                ? categoryUrl(stone.brand.url, stone.type)
                                : null
                        }
                        products={more}
                    />
                    <QuoteBar />
                </div>
            </div>
        </>
    );
}

function Chips({ title, items }: { title: string; items: string[] }) {
    if (items.length === 0) {
        return null;
    }

    return (
        <div className="border-t border-border pt-5">
            <h3 className={smallHeading}>{title}</h3>
            <ul className="flex flex-wrap gap-2">
                {items.map((item) => (
                    <li
                        key={item}
                        className="border border-border px-3 py-1.5 text-sm text-secondary-foreground"
                    >
                        {item}
                    </li>
                ))}
            </ul>
        </div>
    );
}

function Bullets({ title, items }: { title: string; items: string[] }) {
    if (items.length === 0) {
        return <div />;
    }

    return (
        <div>
            <h3 className={smallHeading}>{title}</h3>
            <ul className="flex flex-col gap-2.5">
                {items.map((item) => (
                    <li
                        key={item}
                        className="flex items-start gap-3 text-[0.9375rem] leading-relaxed text-secondary-foreground"
                    >
                        <span
                            aria-hidden
                            className="mt-2.5 size-1 shrink-0 rounded-full bg-foreground"
                        />
                        {item}
                    </li>
                ))}
            </ul>
        </div>
    );
}
