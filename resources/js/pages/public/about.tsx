import { Head, Link } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import { company } from '@/components/public/contact-details';
import { contact } from '@/routes';
import brandRoutes from '@/routes/brands';
import type { BrandCard } from '@/types/public';

/** The square Cucine Lube logo needs to be larger to read as large as the others. */
const logoBoost: Record<string, number> = { cucine: 1.9 };

const careers = `mailto:${company.email}?subject=${encodeURIComponent('Careers at Regray')}`;

export default function About({
    brands,
    figures,
}: {
    brands: BrandCard[];
    figures: { brands: number; stones: number; projects: number };
}) {
    const stats = [
        { value: '1,000+', label: 'Spaces installed' },
        { value: figures.brands, label: 'Brands in the group' },
        { value: figures.stones, label: 'Stones in the collection' },
        { value: figures.projects, label: 'Featured showcases' },
    ];

    return (
        <>
            <Head title="About Regray" />
            <section className="flex flex-col items-center gap-6 px-5 pt-[clamp(3.5rem,7vw,6rem)] pb-[clamp(3rem,6vw,5rem)] text-center">
                <p className="text-[0.9375rem] font-semibold tracking-[0.04em] text-muted-foreground uppercase">
                    Discover
                </p>
                <h1 className="font-display text-[clamp(2rem,3.4vw,3.25rem)] leading-[1.1] font-light tracking-[-0.01em] text-balance">
                    About Regray
                </h1>
                <p className="max-w-170 text-[clamp(1.125rem,1.3vw,1.25rem)] leading-relaxed text-pretty">
                    Regray brings natural stone, kitchens and interiors together
                    in one place, with one showroom and one team to help you
                    from the first idea to the finished room.
                </p>
            </section>
            <div className="px-4 sm:px-8">
                <div className="aspect-4/3 overflow-hidden rounded-md bg-muted min-[700px]:aspect-[21/9]">
                    <img
                        alt="A wall of book-matched quartzite slabs in a restaurant Regray finished"
                        fetchPriority="high"
                        className="size-full object-cover"
                        src="/images/site/discover-menu.jpg"
                    />
                </div>
            </div>
            <section
                id="story"
                aria-labelledby="about-story"
                className="mx-auto grid max-w-6xl scroll-mt-24 grid-cols-1 gap-x-16 gap-y-8 px-5 py-[clamp(3.5rem,7vw,6rem)] md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]"
            >
                <h2
                    id="about-story"
                    className="font-display text-[clamp(1.625rem,2.2vw,2.125rem)] font-light"
                >
                    Our story
                </h2>
                <div className="flex flex-col gap-5 text-[1.0625rem] leading-relaxed text-pretty">
                    <p>
                        Regray Stone was established in 2022, and it started
                        because we really love natural stone. We wanted to share
                        that admiration with others, so we began by bringing in
                        beautiful stones like Patagonia Quartzite.
                    </p>
                    <p>
                        We carefully source premium natural stone from trusted
                        quarries, selecting only slabs that meet our standards
                        for strength, consistency and character. From expert
                        fabrication to meticulous installation, every detail is
                        handled with care, so each space keeps its beauty for
                        years.
                    </p>
                    <p>
                        Today Regray brings that same care to trusted European
                        brands of kitchens, wardrobes, doors and sintered stone.
                        Our team looks after each client from the first visit to
                        the final installation.
                    </p>
                </div>
            </section>
            <section
                aria-label="Regray in figures"
                className="px-4 pb-[clamp(5rem,9vw,8rem)] sm:px-8"
            >
                <dl className="mx-auto grid max-w-5xl grid-cols-2 gap-8 lg:grid-cols-4">
                    {stats.map((stat) => (
                        <div
                            key={stat.label}
                            className="flex flex-col items-center gap-2 border-t border-foreground pt-5 text-center"
                        >
                            <dd className="order-first font-display text-[clamp(2rem,3vw,2.75rem)] font-light tabular-nums">
                                {stat.value}
                            </dd>
                            <dt className="text-[0.9375rem] font-semibold tracking-[0.04em] text-muted-foreground uppercase">
                                {stat.label}
                            </dt>
                        </div>
                    ))}
                </dl>
            </section>
            <section
                id="group"
                aria-labelledby="about-group"
                className="scroll-mt-24 pb-[clamp(5rem,9vw,8rem)]"
            >
                <div className="flex flex-col items-center gap-4 px-4 pb-[clamp(2rem,4vw,3.5rem)] text-center sm:px-8">
                    <h2
                        id="about-group"
                        className="font-display text-[clamp(1.5rem,2vw,1.875rem)] font-light tracking-[0.02em] uppercase"
                    >
                        The Regray Group
                    </h2>
                    <p className="max-w-150 text-[1.0625rem] leading-relaxed text-pretty text-muted-foreground">
                        Each brand keeps its own craft. Together they share one
                        showroom and one team.
                    </p>
                </div>
                <div className="overflow-hidden motion-reduce:overflow-x-auto motion-reduce:px-4 motion-reduce:sm:px-8">
                    <ul
                        aria-label="Brands of the Regray Group"
                        className="flex w-max marquee focus-within:[animation-play-state:paused] hover:[animation-play-state:paused]"
                        style={{ '--marquee-duration': '50s' } as CSSProperties}
                    >
                        {[false, true].flatMap((copy) =>
                            brands.map((brand) => (
                                <li
                                    key={`${brand.slug}-${copy}`}
                                    aria-hidden={copy || undefined}
                                    className={`w-[86vw] shrink-0 pr-4 min-[700px]:pr-7 sm:w-[clamp(24rem,50vw,46rem)] ${copy ? 'motion-reduce:hidden' : ''}`}
                                >
                                    <Link
                                        href={brand.url}
                                        tabIndex={copy ? -1 : undefined}
                                        className="group relative flex aspect-3/2 items-center justify-center overflow-hidden rounded-md bg-night"
                                    >
                                        {brand.cover && (
                                            <img
                                                alt=""
                                                loading="lazy"
                                                className="absolute inset-0 size-full object-cover opacity-70 transition-[opacity,transform] duration-700 group-hover:scale-[1.03] group-hover:opacity-90 motion-reduce:transition-none"
                                                src={brand.cover}
                                            />
                                        )}
                                        <img
                                            alt={copy ? '' : brand.name}
                                            className="relative h-[calc(clamp(2rem,4vw,3.5rem)*var(--logo-boost))] max-w-[70%] object-contain"
                                            src={brand.logo}
                                            style={
                                                {
                                                    '--logo-boost':
                                                        logoBoost[brand.slug] ??
                                                        1,
                                                } as CSSProperties
                                            }
                                        />
                                    </Link>
                                </li>
                            )),
                        )}
                    </ul>
                </div>
                <div className="mt-10 flex justify-center px-4 sm:px-8">
                    <Link
                        href={brandRoutes.index()}
                        className="inline-flex min-h-13 items-center justify-center rounded-md border border-foreground px-7 py-3.5 text-center text-base font-semibold transition-colors hover:bg-foreground hover:text-background"
                    >
                        All brands
                    </Link>
                </div>
            </section>
            <section
                id="vision"
                aria-labelledby="about-vision"
                className="scroll-mt-24 bg-black px-5 py-[clamp(4.5rem,9vw,8rem)] text-white"
            >
                <h2 id="about-vision" className="sr-only">
                    Mission & vision
                </h2>
                <div className="mx-auto grid max-w-6xl grid-cols-1 gap-14 md:grid-cols-2">
                    <div className="flex flex-col gap-5 border-t border-white/40 pt-6">
                        <p className="text-[0.9375rem] font-semibold tracking-[0.04em] text-white/75 uppercase">
                            Our mission
                        </p>
                        <p className="font-display text-[clamp(1.375rem,2vw,1.875rem)] leading-snug font-light text-pretty">
                            To provide our customers with durable, stylish
                            products that combine natural beauty with luxurious
                            design, ensuring lasting quality and customer
                            satisfaction.
                        </p>
                    </div>
                    <div className="flex flex-col gap-5 border-t border-white/40 pt-6">
                        <p className="text-[0.9375rem] font-semibold tracking-[0.04em] text-white/75 uppercase">
                            Our vision
                        </p>
                        <p className="font-display text-[clamp(1.375rem,2vw,1.875rem)] leading-snug font-light text-pretty">
                            To become a leading brand in bespoke natural stone
                            and furniture design, known for elevating spaces
                            with timeless elegance and unmatched craftsmanship.
                        </p>
                    </div>
                </div>
            </section>
            <div className="mx-auto grid max-w-6xl grid-cols-1 gap-x-16 gap-y-14 px-5 py-[clamp(4.5rem,9vw,8rem)] md:grid-cols-2">
                <section
                    id="partnerships"
                    aria-labelledby="about-partnerships"
                    className="flex scroll-mt-24 flex-col items-start gap-5"
                >
                    <h2
                        id="about-partnerships"
                        className="font-display text-[clamp(1.5rem,2vw,1.875rem)] font-light"
                    >
                        Partnerships
                    </h2>
                    <p className="text-[1.0625rem] leading-relaxed text-pretty">
                        Architects, interior designers, contractors and
                        suppliers: we would be glad to work with you, from
                        specifying a stone to supplying a whole project.
                    </p>
                    <Link
                        href={contact()}
                        className="inline-flex min-h-13 items-center justify-center rounded-md bg-foreground px-7 py-3.5 text-center text-base font-semibold text-background transition-colors hover:bg-foreground/80"
                    >
                        Partner with us
                    </Link>
                </section>
                <section
                    id="careers"
                    aria-labelledby="about-careers"
                    className="flex scroll-mt-24 flex-col items-start gap-5"
                >
                    <h2
                        id="about-careers"
                        className="font-display text-[clamp(1.5rem,2vw,1.875rem)] font-light"
                    >
                        Careers
                    </h2>
                    <p className="text-[1.0625rem] leading-relaxed text-pretty">
                        Interested in joining the Regray team? Email us at{' '}
                        <a
                            href={careers}
                            className="underline underline-offset-4"
                        >
                            {company.email}
                        </a>{' '}
                        and tell us about yourself.
                    </p>
                    <a
                        href={careers}
                        className="inline-flex min-h-13 items-center justify-center rounded-md border border-foreground px-7 py-3.5 text-center text-base font-semibold transition-colors hover:bg-foreground hover:text-background"
                    >
                        Email the team
                    </a>
                </section>
            </div>
        </>
    );
}
