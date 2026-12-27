import { Head, Link } from '@inertiajs/react';
import { ProductBreadcrumb } from '@/components/public/breadcrumb';
import { ProductGallery } from '@/components/public/product-gallery';
import { QuoteActions, QuoteBar } from '@/components/public/quote-actions';
import { RelatedProducts } from '@/components/public/related-products';
import { categoryUrl } from '@/lib/catalog-links';
import { showroom } from '@/routes';
import type { ProductCard } from '@/types/public';

type Furniture = {
    slug: string;
    name: string;
    description: string | null;
    type: string;
    is_finished: boolean;
    brand: { name: string; url: string } | null;
    images: string[];
    specs: { label: string; value: string; url: string | null }[];
};

export default function FurnitureShow({
    furniture,
    more,
}: {
    furniture: Furniture;
    more: ProductCard[];
}) {
    const kind = furniture.type.toLowerCase();
    const maker = furniture.brand ? ` by ${furniture.brand.name}` : '';

    return (
        <>
            <Head title={furniture.name}>
                {furniture.description && (
                    <meta name="description" content={furniture.description} />
                )}
            </Head>
            <div className="px-4 py-6 sm:px-8 lg:py-8">
                <div className="w-full pb-24 lg:pb-0">
                    <ProductBreadcrumb
                        trail={
                            furniture.brand
                                ? [
                                      {
                                          label: furniture.brand.name,
                                          url: furniture.brand.url,
                                      },
                                      {
                                          label: furniture.type,
                                          url: categoryUrl(
                                              furniture.brand.url,
                                              furniture.type,
                                          ),
                                      },
                                  ]
                                : []
                        }
                        current={furniture.name}
                    />
                    <section
                        aria-label={furniture.name}
                        className="grid grid-cols-1 items-start gap-[clamp(1.5rem,4vw,4.5rem)] pb-[clamp(3.5rem,7vw,6rem)] md:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)] lg:grid-cols-[minmax(0,1fr)_minmax(22rem,1.2fr)]"
                    >
                        <ProductGallery
                            name={furniture.name}
                            alt={`${furniture.name}, a ${kind} piece${maker}`}
                            images={furniture.images}
                            aspect="aspect-square"
                        />
                        <div className="flex flex-col gap-7">
                            <div className="flex flex-col gap-3">
                                <p className="text-xs tracking-[0.14em] text-secondary-foreground uppercase">
                                    {[furniture.type, furniture.brand?.name]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                                <h1 className="text-[clamp(2rem,3vw,2.875rem)] leading-[1.05] font-light tracking-[0.02em] uppercase">
                                    {furniture.name}
                                </h1>
                                {furniture.description && (
                                    <p className="text-base leading-relaxed text-pretty text-secondary-foreground">
                                        {furniture.description}
                                    </p>
                                )}
                            </div>
                            {furniture.specs.length > 0 && (
                                <dl aria-label="Details">
                                    {furniture.specs.map((spec) => (
                                        <div
                                            key={spec.label}
                                            className="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] items-baseline gap-4 border-b border-border py-4 first:border-t"
                                        >
                                            <dt className="text-xs tracking-[0.12em] text-secondary-foreground uppercase">
                                                {spec.label}
                                            </dt>
                                            <dd className="text-[1.0625rem] leading-snug">
                                                {spec.url ? (
                                                    <Link
                                                        href={spec.url}
                                                        className="underline decoration-foreground/35 underline-offset-4 transition-colors hover:decoration-foreground"
                                                    >
                                                        {spec.value}
                                                    </Link>
                                                ) : (
                                                    spec.value
                                                )}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            )}
                            <div className="flex flex-col gap-3">
                                <QuoteActions />
                                <p className="text-[0.8125rem] leading-relaxed text-secondary-foreground">
                                    {furniture.is_finished
                                        ? 'A returned piece, ready to deliver. Prefer to see it first?'
                                        : 'Made to order. Prefer to see the slabs first?'}{' '}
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
                    <RelatedProducts
                        id="furniture-related"
                        title={`More ${kind}`}
                        allUrl={
                            furniture.brand
                                ? categoryUrl(
                                      furniture.brand.url,
                                      furniture.type,
                                  )
                                : null
                        }
                        products={more}
                        aspect="aspect-square"
                    />
                    <QuoteBar />
                </div>
            </div>
        </>
    );
}
