import { Head, Link } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import type { BrandCard } from '@/types/public';

/** The square Cucine Lube logo needs to be larger to read as large as the others. */
const logoBoost: Record<string, number> = { cucine: 1.9 };

export default function BrandsIndex({ brands }: { brands: BrandCard[] }) {
    return (
        <>
            <Head title="Our brands" />
            <section className="flex flex-col items-center gap-6 px-5 pt-[clamp(3.5rem,7vw,6rem)] pb-[clamp(3rem,6vw,5rem)] text-center">
                <p className="text-[0.9375rem] font-semibold tracking-[0.04em] text-muted-foreground uppercase">
                    Our brands
                </p>
                <h1 className="font-display text-[clamp(2rem,3.4vw,3.25rem)] leading-[1.1] font-light tracking-[-0.01em] text-balance">
                    Every brand. One platform.
                </h1>
                <p className="max-w-170 text-[clamp(1.125rem,1.3vw,1.25rem)] leading-relaxed text-pretty">
                    Regray Stone and leading European makers of surfaces,
                    kitchens, wardrobes, doors and furniture, under one roof.
                </p>
            </section>
            <section
                aria-label="The brands"
                className="px-4 pb-[clamp(5rem,9vw,8rem)] sm:px-8"
            >
                <div className="mx-auto flex flex-wrap justify-center gap-x-7 gap-y-14">
                    {brands.map((brand) => (
                        <article
                            key={brand.slug}
                            className="flex w-full flex-col gap-5 md:w-[calc((100%-1.75rem)/2)] xl:w-[calc((100%-3.5rem)/3)]"
                        >
                            <Link
                                href={brand.url}
                                aria-label={`Discover ${brand.name}`}
                                className="group relative block aspect-4/3 overflow-hidden rounded-md bg-night"
                            >
                                {brand.cover && (
                                    <img
                                        alt=""
                                        loading="lazy"
                                        className="absolute inset-0 size-full object-cover transition-transform duration-1600 ease-[cubic-bezier(.2,.7,.2,1)] group-hover:scale-[1.02] motion-reduce:transition-none"
                                        src={brand.cover}
                                    />
                                )}
                                <div
                                    aria-hidden
                                    className="absolute inset-0 bg-black/30"
                                />
                                <img
                                    alt={brand.name}
                                    className="absolute top-1/2 left-1/2 h-[calc(clamp(2rem,4vw,3.25rem)*var(--logo-boost))] max-w-[70%] -translate-x-1/2 -translate-y-1/2 object-contain"
                                    src={brand.logo}
                                    style={
                                        {
                                            '--logo-boost':
                                                logoBoost[brand.slug] ?? 1,
                                        } as CSSProperties
                                    }
                                />
                            </Link>
                            <div className="flex flex-col items-center gap-3 text-center">
                                <p className="max-w-120 text-[1.0625rem] leading-relaxed text-pretty text-muted-foreground">
                                    {brand.description}
                                </p>
                                <Link
                                    href={brand.url}
                                    className="mt-2 border-b border-current pb-1.5 text-base font-medium transition-opacity hover:opacity-70"
                                >
                                    Discover {brand.name}
                                </Link>
                            </div>
                        </article>
                    ))}
                </div>
            </section>
        </>
    );
}
