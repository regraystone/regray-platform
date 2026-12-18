import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { BrandLogo } from '@/components/public/brand-logo';
import { ProjectCard } from '@/components/public/project-card';
import { WorkGallery } from '@/components/public/work-gallery';
import { about, contact, dashboard, login, register, showroom } from '@/routes';
import blogs from '@/routes/blogs';
import brands from '@/routes/brands';
import type { BrandCard, ProjectCard as Project } from '@/types/public';

const solidDark =
    'inline-flex min-h-13 items-center justify-center rounded-md bg-foreground px-7 py-3.5 text-center text-base font-semibold text-background transition-colors hover:bg-foreground/80';
const outlineDark =
    'inline-flex min-h-13 items-center justify-center rounded-md border border-foreground px-7 py-3.5 text-center text-base font-semibold transition-colors hover:bg-foreground hover:text-background';
const sectionHeading =
    'font-display text-[clamp(1.625rem,2.4vw,2.375rem)] font-light tracking-[0.1em] uppercase';
const lead =
    'max-w-190 text-[clamp(1.125rem,1.3vw,1.25rem)] leading-[1.65] text-pretty';
const textLink =
    'border-b border-current pb-1.5 text-base font-medium transition-opacity hover:opacity-70';

export default function Home({
    brands: brandList,
    projects,
}: {
    brands: BrandCard[];
    projects: Project[];
}) {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Natural stone, kitchens and interiors" />

            <section aria-label="Regray Design Group" className="px-4 sm:px-8">
                <div className="relative h-[calc(100svh-8.5rem)] min-h-115 overflow-hidden rounded-md bg-[#d8d4cd] text-white">
                    <img
                        alt="A living room wall clad in backlit stone, either side of a travertine fireplace"
                        className="size-full object-cover object-[center_45%]"
                        src="/images/site/home-hero.jpg"
                        fetchPriority="high"
                    />
                    <div
                        aria-hidden
                        className="absolute inset-0 bg-[linear-gradient(180deg,rgb(0_0_0/0)_30%,rgb(0_0_0/0.72)_100%),linear-gradient(90deg,rgb(0_0_0/0.35)_0%,rgb(0_0_0/0)_60%)]"
                    />
                    <div className="absolute inset-x-[clamp(1.25rem,4vw,4rem)] bottom-[clamp(1.75rem,5vw,4rem)] flex max-w-205 flex-col gap-3.5">
                        <p className="text-[0.9375rem] font-semibold tracking-[0.04em] uppercase">
                            Regray Design Group
                        </p>
                        <h1 className="font-display text-[clamp(2rem,4vw,3.75rem)] leading-[1.08] font-light tracking-[-0.005em] text-balance">
                            Natural stone, kitchens and interiors for your home.
                        </h1>
                        <p className="max-w-150 text-[clamp(1.0625rem,1.3vw,1.25rem)] leading-relaxed text-pretty text-white/90">
                            To send us a request, book a visit or chat with our
                            team, create your free account first.
                        </p>
                        <div className="mt-2 flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
                            {auth.user ? (
                                <Link
                                    href={dashboard()}
                                    className="inline-flex min-h-13 items-center justify-center rounded-md bg-white px-7 py-3.5 text-base font-semibold text-black transition-colors hover:bg-white/85"
                                >
                                    Go to my account
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href={register()}
                                        className="inline-flex min-h-13 items-center justify-center rounded-md bg-white px-7 py-3.5 text-base font-semibold text-black transition-colors hover:bg-white/85"
                                    >
                                        Create a free account
                                    </Link>
                                    <Link
                                        href={login()}
                                        className="inline-flex min-h-13 items-center justify-center rounded-md border border-white px-7 py-3.5 text-base font-semibold transition-colors hover:bg-white hover:text-black"
                                    >
                                        Log in
                                    </Link>
                                </>
                            )}
                        </div>
                    </div>
                </div>
                <a
                    href="#sign-in"
                    aria-label="Scroll to how to get started"
                    className="flex h-14 items-center justify-center"
                >
                    <span
                        aria-hidden
                        className="size-3 -translate-y-0.75 rotate-45 border-r-[1.5px] border-b-[1.5px] border-foreground"
                    />
                </a>
            </section>

            <section
                id="sign-in"
                aria-labelledby="landing-sign-in"
                className="flex scroll-mt-20 flex-col items-center gap-7 px-4 pt-[clamp(2.5rem,5vw,4.5rem)] pb-[clamp(1rem,3vw,2.5rem)] text-center sm:px-8"
            >
                <p className="text-[0.9375rem] font-semibold tracking-[0.04em] text-ink-muted uppercase">
                    Before you start
                </p>
                <h2 id="landing-sign-in" className={sectionHeading}>
                    Sign in first
                </h2>
                <p className={lead}>
                    To send us a request, book a visit or message our team, you
                    need a free Regray account. You can look at our stones and
                    brands without one.
                </p>
                <video
                    controls
                    playsInline
                    preload="none"
                    poster="/images/site/getting-started.jpg"
                    aria-label="Getting started on Regray: creating an account, logging in, sending a request, booking a showroom visit and chatting with our team"
                    className="mt-4 aspect-video w-full max-w-6xl rounded-md border border-line bg-night"
                >
                    <source
                        src="/videos/regray-tutorial.mp4"
                        type="video/mp4"
                    />
                </video>
                {!auth.user && (
                    <div className="mt-2 flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
                        <Link href={register()} className={solidDark}>
                            Create a free account
                        </Link>
                        <Link href={login()} className={outlineDark}>
                            Log in
                        </Link>
                    </div>
                )}
            </section>

            <section
                id="discover"
                aria-labelledby="landing-discover"
                className="flex scroll-mt-20 flex-col items-center gap-7 px-5 pt-[clamp(3.5rem,7vw,6.5rem)] pb-[clamp(5rem,9vw,8.5rem)] text-center"
            >
                <h2 id="landing-discover" className={sectionHeading}>
                    Discover Regray
                </h2>
                <p className={lead}>
                    Regray brings its own Regray Stone and trusted European
                    brands together in one place. One team helps you choose,
                    measure and install, from the first idea to the finished
                    room.
                </p>
                <Link href={about()} className={`mt-3 ${textLink}`}>
                    Our story
                </Link>
                <img
                    alt="A round backlit onyx dining table with eight chairs, made by Regray Stone"
                    width="1600"
                    height="1200"
                    loading="lazy"
                    className="mt-[clamp(1.5rem,4vw,3.5rem)] aspect-4/3 w-full max-w-330 rounded-md object-cover sm:aspect-16/9"
                    src="/images/site/home-discover.jpg"
                />
            </section>

            <section
                id="brands"
                aria-labelledby="landing-brands"
                className="flex scroll-mt-20 flex-col items-center gap-[clamp(3rem,6vw,5.5rem)] bg-navy px-4 pt-[clamp(4.5rem,8vw,7.5rem)] pb-[clamp(5.5rem,9vw,8.5rem)] text-center text-white sm:px-8"
            >
                <div className="flex flex-col items-center gap-[clamp(1.75rem,3vw,2.75rem)]">
                    <h2 id="landing-brands" className={sectionHeading}>
                        Our brands
                    </h2>
                    <p className={lead}>
                        Stone, kitchens, wardrobes, doors and furniture, each
                        from a brand that specialises in it.
                    </p>
                </div>
                <ul className="flex w-full max-w-330 flex-wrap items-center justify-center gap-y-[clamp(2.5rem,5vw,4.5rem)] [--logo:0.6] md:[--logo:0.85] lg:[--logo:1]">
                    {brandList.map((brand) => (
                        <li
                            key={brand.slug}
                            className="flex w-1/2 min-w-0 justify-center px-[clamp(0.75rem,1.5vw,1.5rem)] md:w-1/3 lg:w-1/6"
                        >
                            <Link
                                href={brand.url}
                                title={brand.name}
                                className="flex min-h-24 w-full items-center justify-center opacity-90 transition-[opacity,transform] duration-300 hover:-translate-y-0.75 hover:opacity-100 motion-reduce:transition-none"
                            >
                                <BrandLogo
                                    slug={brand.slug}
                                    name={brand.name}
                                    src={brand.logo}
                                />
                            </Link>
                        </li>
                    ))}
                </ul>
                <Link href={brands.index()} className={textLink}>
                    All brands
                </Link>
            </section>

            <section
                id="projects"
                aria-labelledby="landing-projects"
                className="flex scroll-mt-20 flex-col items-center gap-[clamp(2.5rem,5vw,4.5rem)] px-4 py-[clamp(4.5rem,8vw,7.5rem)] sm:px-8"
            >
                <div className="flex flex-col items-center gap-[clamp(1.25rem,2.5vw,2rem)] text-center">
                    <h2 id="landing-projects" className={sectionHeading}>
                        Our projects
                    </h2>
                    <p className={lead}>
                        Restaurants, offices, clinics and homes across the
                        Philippines, finished in the stone we supply and
                        install.
                    </p>
                </div>
                <ul className="grid w-full grid-cols-1 gap-x-7 gap-y-9 sm:grid-cols-2 lg:grid-cols-3">
                    {projects.map((project) => (
                        <li key={project.slug}>
                            <ProjectCard project={project} />
                        </li>
                    ))}
                </ul>
                <Link href={blogs.index()} className={outlineDark}>
                    View all projects
                </Link>
            </section>

            <section
                id="regray-stone-work"
                aria-labelledby="landing-regray-stone-work"
                className="flex scroll-mt-20 flex-col gap-[clamp(2.5rem,5vw,4rem)] bg-night py-[clamp(4.5rem,8vw,7.5rem)] text-white"
            >
                <div className="flex flex-col items-center gap-[clamp(1.25rem,2.5vw,2rem)] px-5 text-center">
                    <h2
                        id="landing-regray-stone-work"
                        className={sectionHeading}
                    >
                        Made with Regray Stone
                    </h2>
                    <p className={`${lead} text-white/80`}>
                        Feature walls, kitchens, tables, bathrooms, reception
                        counters and façades, supplied and installed by Regray.
                        Tap a photo to see it large.
                    </p>
                </div>
                <WorkGallery />
            </section>

            <section
                id="online"
                aria-labelledby="landing-online"
                className="scroll-mt-20 px-4 py-[clamp(5rem,9vw,8.5rem)] sm:px-8"
            >
                <div className="grid overflow-hidden rounded-md bg-navy text-white lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
                    <div className="aspect-4/3 overflow-hidden lg:order-last lg:aspect-auto">
                        <img
                            alt="A finished kitchen with a marble island and shelves"
                            loading="lazy"
                            className="size-full object-cover"
                            src="/images/site/home-online.jpg"
                        />
                    </div>
                    <div className="flex flex-col items-start gap-6 px-[clamp(1.5rem,4.5vw,4.5rem)] py-[clamp(2.5rem,6vw,5.5rem)]">
                        <p className="text-[0.9375rem] font-semibold tracking-[0.04em] text-white/75 uppercase">
                            Regray Online
                        </p>
                        <h2
                            id="landing-online"
                            className="font-display text-[clamp(2rem,3.4vw,3.25rem)] leading-[1.1] font-light text-balance"
                        >
                            See our stones from home
                        </h2>
                        <p className="max-w-130 text-[clamp(1.125rem,1.4vw,1.3125rem)] leading-relaxed text-pretty text-white/90">
                            Look at our stones, kitchens and furniture on your
                            phone or computer. When you find something you like,
                            send us a request and our team will help you with
                            the rest.
                        </p>
                        <div className="mt-2 flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
                            {!auth.user && (
                                <Link
                                    href={register()}
                                    className="inline-flex min-h-14 items-center justify-center rounded-md bg-white px-8 py-3.5 text-[1.0625rem] font-semibold text-black transition-colors hover:bg-white/85"
                                >
                                    Sign up for free
                                </Link>
                            )}
                            <Link
                                href={brands.show('regray-stone')}
                                className="inline-flex min-h-14 items-center justify-center rounded-md border border-white px-8 py-3.5 text-[1.0625rem] font-semibold transition-colors hover:bg-white hover:text-black"
                            >
                                See our stones
                            </Link>
                        </div>
                    </div>
                </div>
            </section>

            <section
                id="showroom"
                aria-labelledby="landing-showroom"
                className="scroll-mt-20 px-4 pb-[clamp(5rem,9vw,8.5rem)] sm:px-8"
            >
                <div className="relative flex h-[min(calc(100svh-5rem),52rem)] min-h-115 flex-col items-center justify-center overflow-hidden rounded-md bg-night px-6 text-center text-white">
                    <img
                        alt="The Regray showroom in Makati, with stone slabs on display"
                        loading="lazy"
                        className="absolute inset-0 size-full object-cover object-[center_60%]"
                        src="/images/site/home-showroom.jpg"
                    />
                    <div
                        aria-hidden
                        className="absolute inset-0 bg-[radial-gradient(ellipse_at_center,rgb(0_0_0/0.62)_0%,rgb(0_0_0/0.5)_45%,rgb(0_0_0/0.3)_100%)]"
                    />
                    <div className="relative flex max-w-170 flex-col items-center gap-5">
                        <p className="text-[0.9375rem] font-semibold tracking-[0.04em] uppercase">
                            Our showroom in Makati
                        </p>
                        <h2
                            id="landing-showroom"
                            className="font-display text-[clamp(2rem,3.8vw,3.5rem)] leading-[1.1] font-light text-balance"
                        >
                            Come and see it in person
                        </h2>
                        <p className="text-[clamp(1.125rem,1.4vw,1.3125rem)] leading-relaxed text-pretty text-white/90">
                            Touch the stone, open the kitchens and talk to our
                            team. Open every day, 10AM to 6PM.
                        </p>
                        <Link
                            href={showroom()}
                            className="mt-3 inline-flex min-h-13 items-center justify-center rounded-md bg-white px-8 py-3.5 text-base font-semibold text-black transition-colors hover:bg-white/85"
                        >
                            Plan your visit
                        </Link>
                    </div>
                </div>
            </section>

            <Feature
                id="news"
                title="Blogs"
                image="/images/site/home-blogs.jpg"
                imagePosition="object-[center_60%]"
                href={blogs.index().url}
                action="All blogs"
                className="pb-[clamp(5rem,9vw,8.5rem)] md:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]"
            >
                Homes and spaces we have recently finished across the
                Philippines.
            </Feature>

            <Feature
                id="contact"
                title="Contact"
                image="/images/site/home-contact.jpg"
                imagePosition="object-[center_65%]"
                href={contact().url}
                action="Contact us"
                className="border-t border-border py-[clamp(4.5rem,8vw,7.5rem)] md:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]"
                imageFirst={false}
            >
                Have a question about a stone, a project or a visit? Our team is
                happy to help.
            </Feature>
        </>
    );
}

/** A photo beside a heading, a line and a button. */
function Feature({
    id,
    title,
    image,
    imagePosition,
    href,
    action,
    className,
    imageFirst = true,
    children,
}: {
    id: string;
    title: string;
    image: string;
    imagePosition: string;
    href: string;
    action: string;
    className: string;
    imageFirst?: boolean;
    children: ReactNode;
}) {
    return (
        <section
            id={id}
            aria-labelledby={`landing-${id}`}
            className={`grid scroll-mt-20 items-center gap-[clamp(2.25rem,5vw,5.5rem)] px-4 sm:px-8 ${className}`}
        >
            <Link
                href={href}
                tabIndex={-1}
                aria-hidden
                className={`group block aspect-4/3 overflow-hidden rounded-md md:aspect-5/4 ${imageFirst ? 'bg-[#d9d9d9]' : 'bg-night md:order-last'}`}
            >
                <img
                    alt=""
                    loading="lazy"
                    className={`size-full object-cover transition-transform duration-1600 ease-[cubic-bezier(.2,.7,.2,1)] group-hover:scale-[1.02] motion-reduce:transition-none ${imagePosition}`}
                    src={image}
                />
            </Link>
            <div className="flex flex-col items-center gap-6 text-center md:items-start md:text-left">
                <h2 id={`landing-${id}`} className={sectionHeading}>
                    {title}
                </h2>
                <p className={lead}>{children}</p>
                <Link href={href} className={`mt-2 ${outlineDark}`}>
                    {action}
                </Link>
            </div>
        </section>
    );
}
