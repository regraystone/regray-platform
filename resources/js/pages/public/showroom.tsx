import { Head, Link, usePage } from '@inertiajs/react';
import { company } from '@/components/public/contact-details';
import { dashboard, login } from '@/routes';
import type { ProjectCard } from '@/types/public';

const directions =
    'https://www.google.com/maps/dir/?api=1&destination=Regray%20Stone%20%26%20Furniture%2C%20Yakal%2C%20Corner%20Yakal%2C%20Makati%20City%2C%20Metro%20Manila%2C%20Philippines';
const mapEmbed =
    'https://www.google.com/maps?q=Calcan+Building+1195+Chino+Roces+Avenue+Makati&output=embed';

const visit = [
    [
        'Browse the slabs',
        'See each slab’s colour, veining and finish up close, and compare stones side by side.',
    ],
    [
        'Talk it through',
        'Our team helps you choose the stone, the finish and the service for your project.',
    ],
    [
        'Get a quotation',
        'When you are ready, we measure your space and send you a quotation.',
    ],
];

const solid =
    'inline-flex min-h-13 items-center justify-center rounded-md bg-foreground px-7 py-3.5 text-center text-base font-semibold text-background transition-colors hover:bg-foreground/80';
const outline =
    'inline-flex min-h-13 items-center justify-center rounded-md border border-foreground px-7 py-3.5 text-center text-base font-semibold transition-colors hover:bg-foreground hover:text-background';
const label =
    'text-[0.9375rem] font-semibold tracking-[0.04em] text-muted-foreground uppercase';

export default function Showroom({ projects }: { projects: ProjectCard[] }) {
    const { auth } = usePage().props;
    // Booking a visit or asking the team needs an account: a guest signs in first.
    const account = auth.user ? dashboard() : login();

    return (
        <>
            <Head title="Showroom" />
            <section className="flex flex-col items-center gap-6 px-5 pt-[clamp(3.5rem,7vw,6rem)] pb-[clamp(3rem,6vw,5rem)] text-center">
                <p className={label}>Showroom</p>
                <h1 className="font-display text-[clamp(2rem,3.4vw,3.25rem)] leading-[1.1] font-light tracking-[-0.01em] text-balance">
                    See the stone in person
                </h1>
                <p className="max-w-170 text-[clamp(1.125rem,1.3vw,1.25rem)] leading-relaxed text-pretty">
                    Visit our showroom in Makati to see and touch real stone
                    slabs, from quartzite and marble to backlit onyx, and talk
                    to our team about your home.
                </p>
            </section>
            <div className="px-4 sm:px-8">
                <div className="aspect-4/3 overflow-hidden rounded-md bg-muted min-[700px]:aspect-[21/9]">
                    <img
                        alt="The Regray showroom's glass front in Makati, with stone slabs on display inside"
                        fetchPriority="high"
                        className="size-full object-cover object-[center_60%]"
                        src="/images/site/home-showroom.jpg"
                    />
                </div>
            </div>
            <section
                aria-label="Visiting the showroom"
                className="mx-auto grid max-w-5xl grid-cols-1 gap-10 px-5 py-[clamp(3.5rem,7vw,6rem)] text-center md:grid-cols-3"
            >
                {visit.map(([title, text]) => (
                    <div
                        key={title}
                        className="flex flex-col gap-3 border-t border-foreground pt-5"
                    >
                        <h2 className="font-display text-[clamp(1.1875rem,1.4vw,1.3125rem)]">
                            {title}
                        </h2>
                        <p className="text-[1.0625rem] leading-relaxed text-pretty text-muted-foreground">
                            {text}
                        </p>
                    </div>
                ))}
            </section>
            {projects.length > 0 && (
                <section
                    id="gallery"
                    aria-labelledby="showroom-gallery"
                    className="scroll-mt-24 px-4 pb-[clamp(5rem,9vw,8rem)] sm:px-8"
                >
                    <div className="flex flex-col items-center gap-4 pb-[clamp(2rem,4vw,3.5rem)] text-center">
                        <h2
                            id="showroom-gallery"
                            className="font-display text-[clamp(1.5rem,2vw,1.875rem)] font-light tracking-[0.02em] uppercase"
                        >
                            Gallery
                        </h2>
                        <p className="max-w-150 text-[1.0625rem] leading-relaxed text-pretty text-muted-foreground">
                            The stones you see in the showroom, finished in
                            spaces across the Philippines.
                        </p>
                    </div>
                    <ul className="grid grid-cols-1 gap-4 min-[700px]:gap-7 sm:grid-cols-2 lg:grid-cols-3">
                        {projects.map((project) => (
                            <li key={project.slug}>
                                <Link
                                    href={project.url}
                                    className="group flex flex-col gap-3"
                                >
                                    <div className="aspect-4/5 overflow-hidden rounded-md bg-muted">
                                        <img
                                            alt=""
                                            loading="lazy"
                                            className="size-full object-cover transition-transform duration-1600 ease-[cubic-bezier(.2,.7,.2,1)] group-hover:scale-[1.02] motion-reduce:transition-none"
                                            src={project.cover}
                                        />
                                    </div>
                                    <span className="flex justify-between gap-4 border-t border-border pt-3 text-[1.0625rem]">
                                        <span>{project.name}</span>
                                        <span className="text-right text-muted-foreground">
                                            {project.location} · {project.year}
                                        </span>
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            <section
                id="location"
                aria-labelledby="showroom-location"
                className="grid scroll-mt-24 grid-cols-1 gap-x-12 gap-y-10 px-4 pb-[clamp(5rem,9vw,8rem)] sm:px-8 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]"
            >
                <div className="flex flex-col gap-6 self-center">
                    <h2
                        id="showroom-location"
                        className="font-display text-[clamp(1.5rem,2vw,1.875rem)] font-light tracking-[0.02em] uppercase"
                    >
                        Location & directions
                    </h2>
                    <dl className="flex flex-col gap-5 text-[1.0625rem] leading-relaxed">
                        <div>
                            <dt className={label}>Address</dt>
                            <dd>{company.address}</dd>
                        </div>
                        <div>
                            <dt className={label}>Hours</dt>
                            <dd>{company.hours}</dd>
                        </div>
                        <div>
                            <dt className={label}>Call us</dt>
                            <dd className="flex flex-wrap gap-x-4">
                                {company.phones.map((phone) => (
                                    <a
                                        key={phone.href}
                                        href={phone.href}
                                        className="underline-offset-4 hover:underline"
                                    >
                                        {phone.label}
                                    </a>
                                ))}
                            </dd>
                        </div>
                    </dl>
                    <a
                        href={directions}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="self-start border-b border-current pb-1.5 text-base font-medium transition-opacity hover:opacity-70"
                    >
                        Get directions ↗
                        <span className="sr-only"> (opens in a new tab)</span>
                    </a>
                </div>
                <div className="aspect-4/3 overflow-hidden rounded-md bg-muted lg:aspect-auto lg:min-h-105">
                    <iframe
                        title="Map: Calcan Building, 1195 Chino Roces Avenue, Makati City"
                        src={mapEmbed}
                        loading="lazy"
                        referrerPolicy="no-referrer-when-downgrade"
                        className="size-full border-0"
                    />
                </div>
            </section>
            <section
                id="book"
                aria-labelledby="showroom-book"
                className="flex scroll-mt-24 flex-col items-center gap-6 px-5 pb-[clamp(5rem,9vw,8rem)] text-center"
            >
                <h2
                    id="showroom-book"
                    className="font-display text-[clamp(1.625rem,2.2vw,2.125rem)] font-light"
                >
                    Book a visit
                </h2>
                <p className="max-w-150 text-[1.0625rem] leading-relaxed text-pretty">
                    Choose a time to visit the showroom, or ask us to come and
                    measure your space.
                </p>
                <div className="mt-2 flex flex-wrap justify-center gap-4">
                    <Link href={account} className={solid}>
                        Book a visit
                    </Link>
                    <Link href={account} className={outline}>
                        Ask the team first
                    </Link>
                </div>
            </section>
        </>
    );
}
