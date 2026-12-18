import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { BrandLogo } from '@/components/public/brand-logo';
import { company } from '@/components/public/contact-details';
import { socialIcon } from '@/components/public/social-links';
import { login, showroom } from '@/routes';
import blogs from '@/routes/blogs';
import brands from '@/routes/brands';
import type { BrandCard, ProjectCard } from '@/types/public';

type Profile = BrandCard & {
    facts: { label: string; value: string }[];
    socials: { platform: string; label: string; url: string }[];
};

const services = [
    {
        name: 'Sourcing',
        text: 'Premium natural stone from trusted quarries, with only the slabs that meet our standards for strength, consistency and character.',
    },
    {
        name: 'Fabrication',
        text: 'Expert fabrication, with every detail handled with care.',
    },
    {
        name: 'Installation',
        text: 'Meticulous installation, nationwide, so each space keeps its beauty for years.',
    },
];

const sectionHeading =
    'font-display text-[clamp(1.5rem,2vw,2rem)] font-light tracking-[0.06em] uppercase';
const squareButton =
    'inline-flex min-h-12.5 items-center justify-center px-6 text-[0.8125rem] font-semibold tracking-[0.08em] uppercase transition-colors';

export default function CompanyProfile({
    brand,
    figures,
    projects,
}: {
    brand: Profile;
    figures: { stones: number; furniture: number; projects: number };
    projects: ProjectCard[];
}) {
    const stats = [
        { value: '1,000+', label: 'Spaces installed' },
        { value: '2022', label: 'Established' },
        { value: figures.stones, label: 'Stones in our collection' },
        { value: figures.furniture, label: 'Pieces of furniture' },
        { value: figures.projects, label: 'Finished projects' },
    ];

    return (
        <>
            <Head title={`${brand.name} company profile`} />
            <div className="px-4 py-6 sm:px-8 lg:py-8">
                <div className="w-full font-light">
                    <section
                        aria-label={`${brand.name} company profile`}
                        className="relative h-[60svh] min-h-100 overflow-hidden bg-night text-white"
                    >
                        <img
                            alt=""
                            fetchPriority="high"
                            className="absolute inset-0 size-full object-cover"
                            src="/images/site/company-profile.jpg"
                        />
                        <div
                            aria-hidden
                            className="absolute inset-0 bg-[linear-gradient(180deg,rgb(0_0_0/0.3)_0%,rgb(0_0_0/0)_30%,rgb(0_0_0/0.1)_50%,rgb(0_0_0/0.7)_100%)]"
                        />
                        <nav
                            aria-label="Breadcrumb"
                            className="absolute top-[clamp(1.25rem,2.5vw,2.25rem)] left-[clamp(1.25rem,3vw,3rem)] text-xs tracking-[0.08em] uppercase"
                        >
                            <ol className="flex flex-wrap gap-2">
                                <li>
                                    <Link
                                        href={brand.url}
                                        className="hover:underline"
                                    >
                                        ← {brand.name}
                                    </Link>
                                </li>
                                <li aria-hidden>/</li>
                                <li aria-current="page">Company profile</li>
                            </ol>
                        </nav>
                        <div className="absolute inset-x-[clamp(1.25rem,3vw,3rem)] bottom-[clamp(1.75rem,4vw,3.5rem)] flex max-w-200 flex-col gap-5">
                            <p className="text-[0.8125rem] tracking-[0.14em] text-white/85 uppercase">
                                Company profile
                            </p>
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
                    </section>

                    <section
                        aria-labelledby="profile-who"
                        className="grid gap-[clamp(2.5rem,6vw,7.5rem)] py-[clamp(4rem,8vw,7.5rem)] lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]"
                    >
                        <div className="flex max-w-190 flex-col gap-6">
                            <h2
                                id="profile-who"
                                className="text-[0.8125rem] tracking-[0.14em] text-muted-foreground uppercase"
                            >
                                Who we are
                            </h2>
                            <p className="font-display text-[clamp(1.5rem,2.3vw,2.25rem)] leading-[1.3] font-light text-pretty">
                                {brand.description}
                            </p>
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

                    <section
                        aria-label={`${brand.name} in figures`}
                        className="border-y border-border py-[clamp(2.5rem,5vw,4rem)]"
                    >
                        <dl className="flex flex-wrap justify-center gap-x-8 gap-y-10">
                            {stats.map((stat) => (
                                <div
                                    key={stat.label}
                                    className="flex basis-[calc((100%-2rem)/2)] flex-col items-center gap-2 text-center sm:basis-[calc((100%-4rem)/3)] lg:basis-[calc((100%-8rem)/5)]"
                                >
                                    <dd className="order-first font-display text-[clamp(2rem,3vw,2.75rem)] font-light tabular-nums">
                                        {stat.value}
                                    </dd>
                                    <dt className="text-[0.8125rem] tracking-[0.14em] text-muted-foreground uppercase">
                                        {stat.label}
                                    </dt>
                                </div>
                            ))}
                        </dl>
                    </section>

                    <section
                        aria-labelledby="profile-story"
                        className="grid gap-x-16 gap-y-8 py-[clamp(4rem,8vw,7.5rem)] md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]"
                    >
                        <h2 id="profile-story" className={sectionHeading}>
                            Our story
                        </h2>
                        <div className="flex max-w-170 flex-col gap-5 text-[1.0625rem] leading-relaxed text-pretty">
                            <p>
                                Regray Stone was established in 2022, and it
                                started because we really love natural stone. We
                                wanted to share that admiration with others, so
                                we began by bringing in beautiful stones like
                                Patagonia Quartzite.
                            </p>
                            <p>
                                We carefully source premium natural stone from
                                trusted quarries, selecting only slabs that meet
                                our standards for strength, consistency and
                                character. From expert fabrication to meticulous
                                installation, every detail is handled with care,
                                so each space keeps its beauty for years.
                            </p>
                        </div>
                    </section>

                    <section
                        aria-labelledby="profile-services"
                        className="border-t border-border py-[clamp(4rem,8vw,7.5rem)]"
                    >
                        <h2
                            id="profile-services"
                            className={`mb-10 ${sectionHeading}`}
                        >
                            What we do
                        </h2>
                        <ol className="grid grid-cols-1 gap-x-8 border-t border-foreground md:grid-cols-3">
                            {services.map((service, index) => (
                                <li
                                    key={service.name}
                                    className="flex flex-col gap-3 border-b border-border py-6 md:border-b-0"
                                >
                                    <span className="text-xs tracking-[0.1em] text-muted-foreground">
                                        {String(index + 1).padStart(2, '0')}
                                    </span>
                                    <span className="font-display text-[clamp(1.25rem,1.6vw,1.5rem)] font-light">
                                        {service.name}
                                    </span>
                                    <span className="text-base leading-relaxed text-pretty text-muted-foreground">
                                        {service.text}
                                    </span>
                                </li>
                            ))}
                        </ol>
                        <div className="mt-10 flex flex-wrap items-center gap-3">
                            <span className="mr-2 text-[0.8125rem] tracking-[0.14em] text-muted-foreground uppercase">
                                What we make
                            </span>
                            <ul className="flex flex-wrap gap-2.5">
                                {[
                                    'Natural stone',
                                    'Bespoke furniture',
                                    'Interior solutions',
                                ].map((item) => (
                                    <li
                                        key={item}
                                        className="border border-border px-4 py-2 text-[0.9375rem]"
                                    >
                                        {item}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </section>

                    <section
                        aria-labelledby="profile-vision"
                        className="-mx-4 bg-black px-4 py-[clamp(4.5rem,9vw,8rem)] text-white sm:-mx-8 sm:px-8"
                    >
                        <h2 id="profile-vision" className="sr-only">
                            Mission & vision
                        </h2>
                        <div className="mx-auto grid max-w-6xl grid-cols-1 gap-14 md:grid-cols-2">
                            <div className="flex flex-col gap-5 border-t border-white/40 pt-6">
                                <p className="text-[0.8125rem] tracking-[0.14em] text-white/75 uppercase">
                                    Our mission
                                </p>
                                <p className="font-display text-[clamp(1.375rem,2vw,1.875rem)] leading-snug font-light text-pretty">
                                    To provide our customers with durable,
                                    stylish products that combine natural beauty
                                    with luxurious design, ensuring lasting
                                    quality and customer satisfaction.
                                </p>
                            </div>
                            <div className="flex flex-col gap-5 border-t border-white/40 pt-6">
                                <p className="text-[0.8125rem] tracking-[0.14em] text-white/75 uppercase">
                                    Our vision
                                </p>
                                <p className="font-display text-[clamp(1.375rem,2vw,1.875rem)] leading-snug font-light text-pretty">
                                    To become a leading brand in bespoke natural
                                    stone and furniture design, known for
                                    elevating spaces with timeless elegance and
                                    unmatched craftsmanship.
                                </p>
                            </div>
                        </div>
                    </section>

                    {projects.length > 0 && (
                        <section
                            aria-labelledby="profile-work"
                            className="py-[clamp(4rem,8vw,7.5rem)]"
                        >
                            <div className="mb-10 flex flex-wrap items-end justify-between gap-4">
                                <h2
                                    id="profile-work"
                                    className={sectionHeading}
                                >
                                    Our work
                                </h2>
                                <Link
                                    href={blogs.index()}
                                    className="border-b border-current pb-1 text-[0.8125rem] tracking-[0.06em] uppercase transition-opacity hover:opacity-70"
                                >
                                    See all on Blogs
                                </Link>
                            </div>
                            <ul className="grid grid-cols-1 gap-x-6 gap-y-12 sm:grid-cols-2 lg:grid-cols-3">
                                {projects.map((project) => (
                                    <li key={project.slug}>
                                        <Link
                                            href={project.url}
                                            className="group flex flex-col gap-4"
                                        >
                                            <span className="block aspect-4/3 overflow-hidden bg-muted">
                                                <img
                                                    alt=""
                                                    loading="lazy"
                                                    className="size-full object-cover transition-transform duration-1400 ease-[cubic-bezier(.2,.7,.2,1)] group-hover:scale-[1.03] motion-reduce:transition-none"
                                                    src={project.cover}
                                                />
                                            </span>
                                            <span className="flex flex-col gap-1.5">
                                                <span className="text-[0.8125rem] tracking-[0.06em] text-muted-foreground uppercase">
                                                    {project.year} ·{' '}
                                                    {project.location}
                                                </span>
                                                <span className="font-display text-[clamp(1.125rem,1.4vw,1.3125rem)] leading-snug font-light underline-offset-4 group-hover:underline">
                                                    {project.name}
                                                </span>
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    <section
                        aria-labelledby="profile-visit"
                        className="grid gap-[clamp(2.5rem,6vw,6rem)] border-t border-border py-[clamp(4rem,8vw,7.5rem)] lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)]"
                    >
                        <div className="flex flex-col gap-5">
                            <h2 id="profile-visit" className={sectionHeading}>
                                Visit us
                            </h2>
                            <p className="max-w-110 text-[1.0625rem] leading-relaxed text-pretty text-muted-foreground">
                                See the stones in person at our Makati showroom,
                                or ask the team for a quotation.
                            </p>
                            <div className="mt-2 flex flex-wrap gap-3">
                                <Link
                                    href={showroom()}
                                    className={`${squareButton} bg-foreground text-background hover:bg-foreground/80`}
                                >
                                    Book a visit
                                </Link>
                                <Link
                                    href={login()}
                                    className={`${squareButton} border border-foreground hover:bg-foreground hover:text-background`}
                                >
                                    Request a quote
                                </Link>
                                <Link
                                    href={brands.show(brand.slug)}
                                    className={`${squareButton} border border-foreground hover:bg-foreground hover:text-background`}
                                >
                                    See the collection
                                </Link>
                            </div>
                        </div>
                        <dl className="self-start border-t border-foreground">
                            <Row label="Showroom">{company.address}</Row>
                            <Row label="Hours">{company.hours}</Row>
                            <Row
                                label="Call"
                                className="flex flex-wrap gap-x-4 gap-y-1"
                            >
                                {company.phones.map((phone) => (
                                    <a
                                        key={phone.href}
                                        href={phone.href}
                                        className="underline-offset-4 hover:underline"
                                    >
                                        {phone.label}
                                    </a>
                                ))}
                            </Row>
                            <Row label="Email">
                                <a
                                    href={`mailto:${company.email}`}
                                    className="underline-offset-4 hover:underline"
                                >
                                    {company.email}
                                </a>
                            </Row>
                            {brand.socials.length > 0 && (
                                <Row
                                    label="Follow"
                                    className="flex flex-wrap gap-2.5"
                                    center
                                >
                                    {brand.socials.map((social) => (
                                        <a
                                            key={social.platform}
                                            href={social.url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            aria-label={`${brand.name} on ${social.label} (opens in a new tab)`}
                                            title={`${brand.name} on ${social.label}`}
                                            className="grid size-11 place-items-center border border-foreground transition-colors hover:bg-foreground hover:text-background"
                                        >
                                            {socialIcon(social.platform)}
                                        </a>
                                    ))}
                                </Row>
                            )}
                        </dl>
                    </section>
                </div>
            </div>
        </>
    );
}

function Row({
    label,
    className = '',
    center = false,
    children,
}: {
    label: string;
    className?: string;
    center?: boolean;
    children: ReactNode;
}) {
    return (
        <div
            className={`grid grid-cols-[7rem_1fr] gap-4 border-b border-border py-4 ${center ? 'items-center' : ''}`}
        >
            <dt
                className={`text-xs tracking-[0.1em] text-muted-foreground uppercase ${center ? '' : 'pt-0.5'}`}
            >
                {label}
            </dt>
            <dd className={`text-base leading-normal ${className}`}>
                {children}
            </dd>
        </div>
    );
}
